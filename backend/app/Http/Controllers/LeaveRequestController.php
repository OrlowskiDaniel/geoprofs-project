<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveStatus;
use App\Models\Notification;
use App\Models\NotificationType;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\DB;

class LeaveRequestController extends Controller
{
    /**
     * Get all leave requests for the logged-in employee.
     *
     * Returns only the requests that belong to the authenticated user.
     * Each request includes the leave type, status and reviewer.
     */
    public function index(Request $request)
    {
        $requests = LeaveRequest::with(['leaveType', 'status', 'reviewer'])
            ->where('user_id', $request->user()->id)
            ->get();

        return response()->json($requests);
    }

    /**
     * Get a single leave request by ID.
     *
     * Only returns the request if it belongs to the logged-in user.
     * Returns 403 if the request belongs to someone else.
     */
    public function show(Request $request, int $id)
    {
        $leaveRequest = LeaveRequest::with(['leaveType', 'status', 'reviewer'])->findOrFail($id);

        if ($leaveRequest->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Geen toegang'], 403);
        }

        return response()->json($leaveRequest);
    }

    /**
     * Submit a new leave request.
     *
     * Creates a new leave request for the logged-in employee. The status is
     * automatically set to "In behandeling". If the leave type deducts from
     * the balance, the remaining balance is checked first using days_per_year
     * from the leave_balances table for the correct year.
     *
     * @param int leave_type_id
     * @param string start_date Format: YYYY-MM-DD
     * @param string end_date Format: YYYY-MM-DD, must be on or after start_date
     * @param string reason Reason for the leave request
     * @param int number_of_days Number of working days
     * @param bool personal_leave Whether this is a personal leave request
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'leave_type_id' => 'required|exists:leave_types,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string',
            'personal_leave' => 'boolean',
        ]);

        // Calculate number of days automatically from start and end date
        $validated['number_of_days'] = \Carbon\Carbon::parse($validated['start_date'])
            ->diffInDays(\Carbon\Carbon::parse($validated['end_date'])) + 1;

        $pendingStatus = LeaveStatus::where('name', 'In behandeling')->firstOrFail();

        $leaveType = \App\Models\LeaveType::findOrFail($validated['leave_type_id']);

        if ($leaveType->deducts_from_balance) {
            $year = \Carbon\Carbon::parse($validated['start_date'])->year;

            $balance = LeaveBalance::where('user_id', $request->user()->id)
                ->where('leave_type_id', $validated['leave_type_id'])
                ->where('year', $year)
                ->first();

            $remainingDays = $balance->days_per_year ?? 0;

            if ($validated['number_of_days'] > $remainingDays) {
                return response()->json(['message' => 'Niet genoeg verlofdagen beschikbaar'], 422);
            }
        }

        $leaveRequest = LeaveRequest::create([
            'user_id' => $request->user()->id,
            'status_id' => $pendingStatus->id,
            ...$validated,
        ]);

        // Check if the request is unexpected based on leave type rules:
        // - Ziekmelding: always unexpected
        // - Verlofaanvraag: unexpected if start_date is within 2 weeks
        // - Persoonlijke dag: unexpected if start_date is within 2 days
        $startDate = \Carbon\Carbon::parse($validated['start_date'])->startOfDay();

        $isUnexpected = match($leaveType->name) {
            'Ziekmelding' => $startDate->gte(now()->startOfDay()),
            'Verlofaanvraag' => $startDate->gte(now()->startOfDay()) && $startDate->lte(now()->addWeeks(2)->startOfDay()),
            'Persoonlijke dag' => $startDate->gte(now()->startOfDay()) && $startDate->lte(now()->addDays(2)->startOfDay()),
            default => false,
        };

        if ($isUnexpected) {
            $employee = $request->user();

            // Find the manager of the employee's department
            $managerId = DB::table('departments')
                ->where('id', $employee->department_id)
                ->value('manager_id');

            if ($managerId) {
                $notificationTypeName = 'Onvoorziene afwezigheid ' . $leaveType->name;
                $notificationType = NotificationType::where('name', $notificationTypeName)->first();

                Notification::create([
                    'receiver_id' => $managerId,
                    'leave_request_id' => $leaveRequest->id,
                    'notification_type_id' => $notificationType->id,
                    'message' => $employee->first_name . ' ' . $employee->last_name . ' heeft een onvoorziene afwezigheid gemeld voor ' . $validated['start_date'] . '.',
                    'is_read' => false,
                ]);
            }

            // Write to audit log
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'onvoorziene_afwezigheid',
                'entity_type' => 'leave_request',
                'entity_id' => $leaveRequest->id,
                'new_value' => 'start_date: ' . $validated['start_date'],
                'ip_address' => $request->ip(),
            ]);
        }

        return response()->json($leaveRequest, 201);
    }

    /**
     * Approve or reject a leave request (manager only).
     *
     * Only managers, office managers and administrators can use this endpoint.
     * A manager can only review requests from employees in their department.
     * A notification is automatically sent to the employee when the status changes.
     * Balance is deducted on approval and restored on rejection using a transaction.
     *
     * @param string status Either "Goedgekeurd" or "Afgekeurd"
     * @param string|null rejection_reason Required when status is "Afgekeurd"
     */
    public function update(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:Goedgekeurd,Afgekeurd',
            'rejection_reason' => 'nullable|string|required_if:status,Afgekeurd',
        ]);

        $manager = $request->user();

        // Block if the user is not a manager
        $managerRole = \App\Models\Role::where('name', 'Manager')
            ->orWhere('name', 'Office Manager')
            ->orWhere('name', 'Administrator')
            ->pluck('id');

        if (!in_array($manager->role_id, $managerRole->toArray())) {
            return response()->json(['message' => 'Geen toegang'], 401);
        }

        $leaveRequest = LeaveRequest::where('id', $id)->firstOrFail();
        $userId = $leaveRequest->user_id;
        $user = DB::table('users')->where('id', $userId)->first();
        $managerDepartment = $request->user()->department_id;

        //Check if leave request is in behandeling
        if($leaveRequest->status_id != 1){
            return response()->json(
                "Leave request is niet behandeling."
            );
        }

        // Only allow a manager to review requests from their department
        if($user->department_id != $managerDepartment){
            return response()->json(['message' => 'Niet correcte department'], 401);
        }
        
        // Prevent a manager from approving or rejecting their own request
        if ($leaveRequest->user_id === $manager->id) {
            return response()->json([
                'message' => 'You cannot review your own leave request.',
            ], 403);
        }

        $status = LeaveStatus::where('name', $validated['status'])->firstOrFail();

        // Only send notification if the status actually changes
        $statusChanged = $leaveRequest->status_id !== $status->id;
        $previousStatusName = $leaveRequest->status?->name;

        DB::transaction(function () use ($leaveRequest, $status, $validated, $manager, $statusChanged, $previousStatusName) {
            $leaveRequest->update([
                'status_id' => $status->id,
                'rejection_reason' => $validated['rejection_reason'] ?? null,
                'reviewed_by' => $manager->id,
                'reviewed_at' => now(),
            ]);

            if ($statusChanged) {
                // Mark reminder as read when request is approved or rejected
                Notification::where('leave_request_id', $leaveRequest->id)
                    ->whereHas('notificationType', fn($q) => $q->where('name', 'Herinnering'))
                    ->update(['is_read' => true]);

                $notificationType = NotificationType::where('name', $validated['status'])->first();

                Notification::create([
                    'receiver_id' => $leaveRequest->user_id,
                    'leave_request_id' => $leaveRequest->id,
                    'notification_type_id' => $notificationType->id,
                    'message' => 'Je verlofaanvraag is ' . strtolower($validated['status']) . '.',
                    'is_read' => false,
                ]);

                $leaveType = $leaveRequest->leaveType;
                $year = \Carbon\Carbon::parse($leaveRequest->start_date)->year;

                // Deduct balance when approved
                if ($validated['status'] === 'Goedgekeurd' && $leaveType?->deducts_from_balance) {
                    LeaveBalance::where('user_id', $leaveRequest->user_id)
                        ->where('leave_type_id', $leaveRequest->leave_type_id)
                        ->where('year', $year)
                        ->decrement('days_per_year', $leaveRequest->number_of_days);
                }

                // Restore balance when rejected after being approved
                if ($validated['status'] === 'Afgekeurd' && $leaveType?->deducts_from_balance && $previousStatusName === 'Goedgekeurd') {
                    LeaveBalance::where('user_id', $leaveRequest->user_id)
                        ->where('leave_type_id', $leaveRequest->leave_type_id)
                        ->where('year', $year)
                        ->increment('days_per_year', $leaveRequest->number_of_days);
                }
            }
        });

        return response()->json(
            $leaveRequest->load(['leaveType', 'status', 'user', 'reviewer'])
        );
    }

    /**
     * Delete a leave request.
     *
     * Only the owner of the request can delete it.
     * If the request was approved and the leave type deducts from balance,
     * the days are restored to the user's balance.
     * Returns 204 No Content on success.
     */
    public function destroy(Request $request, int $id)
    {
        $leaveRequest = LeaveRequest::with(['status', 'leaveType'])->findOrFail($id);

        if ($leaveRequest->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Geen toegang'], 403);
        }

        DB::transaction(function () use ($leaveRequest) {
            // Restore balance if the request was approved, using the year from start_date
            if ($leaveRequest->status?->name === 'Goedgekeurd' && $leaveRequest->leaveType?->deducts_from_balance) {
                $year = \Carbon\Carbon::parse($leaveRequest->start_date)->year;

                LeaveBalance::where('user_id', $leaveRequest->user_id)
                    ->where('leave_type_id', $leaveRequest->leave_type_id)
                    ->where('year', $year)
                    ->increment('days_per_year', $leaveRequest->number_of_days);
            }

            $leaveRequest->delete();
        });

        return response()->json(null, 204);
    }

    public function acceptedLeaveRequest(Request $request)
    {
        $isManager = false;
        $token = $request->bearerToken();
        $accessToken = PersonalAccessToken::findToken($token);

        if (!$accessToken) {
            return response()->json(['message' => 'Invalid token'], 401);
        }
        $departmentId = $accessToken->tokenable->department_id;

        if($accessToken->tokenable->role_id != 1){
            $isManager = true;
        }

        $users = count(User::where('department_id', $departmentId)->get());

        if($isManager){
            $leaveRequest = LeaveRequest::with(['user', 'leaveType'])
                ->whereHas('user', function ($query) use ($departmentId) {
                    $query->where('department_id', $departmentId);
                })->where('status_id', 2)->get();

            return response()->json([
                'departmentSize' => $users,
                'leaves' => $leaveRequest,
            ]);
        }else{
            $leaveRequest = LeaveRequest::whereHas('user', function ($query) use ($departmentId) {
                $query->where('department_id', $departmentId);
            })->where('status_id', 2)->select('user_id','start_date', 'end_date')->get();

            return response()->json([
                'departmentSize' => $users,
                'leaves' => $leaveRequest,
            ]);
        }
    }

    public function AcceptMultipleLeaveRequest(Request $request)
    {
        $leaveRequests = $request->leaveRequestIDs;

        if(count($leaveRequests) <= 0){
            return response()->json(
                "Cannot process empty array", 411
            );
        }

        $manager = $request->user();

        $accepted = [];
        $failed = [];
        
        // Only allow a manager to review requests
        if($manager->role_id != 2){
            return response()->json(
                "Not a manager"
            );
        }

        foreach ($leaveRequests as $key => $value) {
            $leaveRequest = LeaveRequest::where('id', $value)->firstOrFail();
            $userId = $leaveRequest->user_id;
            $user = DB::table('users')->where('id', $userId)->first();

            //Check if leave request is in behandeling
            if($leaveRequest->status_id != 1){
                $failed[] = $leaveRequest;
                continue;
            }
            // Only allow a manager to review requests from their department
            if($user->department_id != $manager->department_id){
                $failed[] = $leaveRequest;
                continue;
            }
            // Prevent a manager from approving or rejecting their own request
            if ($leaveRequest->user_id === $manager->id) {
                $failed[] = $leaveRequest;
                continue;
            }

            // Update
            DB::transaction(function () use ($leaveRequest , $manager) {
                $leaveRequest->update([
                    'status_id' => 2,
                    'rejection_reason' => null,
                    'reviewed_by' => $manager->id,
                    'reviewed_at' => now(),
                ]);

                $notificationType = NotificationType::where('name', "Goedgekeurd")->first();

                Notification::create([
                    'receiver_id' => $leaveRequest->user_id,
                    'leave_request_id' => $leaveRequest->id,
                    'notification_type_id' => $notificationType->id,
                    'message' => 'Je verlofaanvraag is ' . strtolower("Goedgekeurd") . '.',
                    'is_read' => false,
                ]);

                $year = \Carbon\Carbon::parse($leaveRequest->start_date)->year;
                LeaveBalance::where('user_id', $leaveRequest->user_id)
                    ->where('leave_type_id', $leaveRequest->leave_type_id)
                    ->where('year', $year)
                    ->decrement('days_per_year', $leaveRequest->number_of_days);
            });

            $accepted[] = $leaveRequest;
        }

        return response()->json([
            "Accepted" => $accepted,
            "Failed to accept" => $failed
        ]);
    }
}
