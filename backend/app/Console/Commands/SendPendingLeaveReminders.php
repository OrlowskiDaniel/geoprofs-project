<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\NotificationType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendPendingLeaveReminders extends Command
{
    protected $signature = 'reminders:send';
    protected $description = 'Send reminders to managers for pending leave requests starting tomorrow';

    public function handle(): void
    {
        $tomorrow = now()->addDay()->toDateString();
        $pendingStatusId = DB::table('leave_statuses')->where('name', 'In behandeling')->value('id');
        $notificationType = NotificationType::where('name', 'Herinnering')->first();

        if (!$notificationType) {
            $this->error('Notification type "Herinnering" not found.');
            return;
        }

        // Find all pending leave requests starting tomorrow
        $pendingRequests = DB::table('leave_requests')
            ->join('users', 'leave_requests.user_id', '=', 'users.id')
            ->join('departments', 'users.department_id', '=', 'departments.id')
            ->where('leave_requests.status_id', $pendingStatusId)
            ->where('leave_requests.start_date', $tomorrow)
            ->whereNotNull('departments.manager_id')
            ->select(
                'leave_requests.id as leave_request_id',
                'leave_requests.start_date',
                'users.first_name',
                'users.last_name',
                'departments.manager_id'
            )
            ->get();

        foreach ($pendingRequests as $request) {
            // Check if a reminder already exists for this request
            $exists = Notification::where('leave_request_id', $request->leave_request_id)
                ->where('notification_type_id', $notificationType->id)
                ->exists();

            if ($exists) {
                continue;
            }

            Notification::create([
                'receiver_id' => $request->manager_id,
                'leave_request_id' => $request->leave_request_id,
                'notification_type_id' => $notificationType->id,
                'message' => $request->first_name . ' ' . $request->last_name . ' heeft een openstaande verlofaanvraag die morgen (' . $request->start_date . ') ingaat.',
                'is_read' => false,
            ]);
        }

        $this->info('Reminders sent for ' . $pendingRequests->count() . ' pending requests.');
    }
}
