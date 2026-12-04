<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExportController extends Controller
{
    /**
     * Export absence data for the manager's department.
     *
     * Returns leave request data for the manager's own team.
     * Only accessible to managers. Export action is logged in the audit trail.
     *
     * @param string format Either "csv", "json" or "xml"
     * @param string period Either "month" (current month) or "year" (current year)
     */
    public function export(Request $request)
    {
        $request->validate([
            'format' => 'required|in:csv,json,xml',
            'period' => 'required|in:month,year',
        ]);

        $manager = $request->user();

        // Check if the user is a manager
        $canExport = DB::table('roles')
            ->where('id', $manager->role_id)
            ->where('check_leave_request', true)
            ->exists();

        if (!$canExport) {
            return response()->json(['message' => 'Geen toegang'], 403);
        }

        $department = DB::table('departments')
            ->where('manager_id', $manager->id)
            ->first();

        if (!$department) {
            return response()->json(['message' => 'Je hebt geen afdeling'], 403);
        }

        // Determine date range based on period
        if ($request->period === 'month') {
            $startDate = now()->startOfMonth()->toDateString();
            $endDate = now()->endOfMonth()->toDateString();
        } else {
            $startDate = now()->startOfYear()->toDateString();
            $endDate = now()->endOfYear()->toDateString();
        }

        // Get leave requests for the manager's team
        $leaveRequests = DB::table('leave_requests')
            ->join('users', 'leave_requests.user_id', '=', 'users.id')
            ->join('leave_types', 'leave_requests.leave_type_id', '=', 'leave_types.id')
            ->join('leave_statuses', 'leave_requests.status_id', '=', 'leave_statuses.id')
            ->where('users.department_id', $department->id)
            ->where('leave_requests.start_date', '>=', $startDate)
            ->where('leave_requests.start_date', '<=', $endDate)
            ->select(
                'users.first_name',
                'users.last_name',
                'leave_types.name as leave_type',
                'leave_requests.start_date',
                'leave_requests.end_date',
                'leave_requests.number_of_days',
                'leave_statuses.name as status'
            )
            ->get();

        // Log the export in the audit trail
        AuditLog::create([
            'user_id' => $manager->id,
            'action' => 'export_afwezigheidsgegevens',
            'entity_type' => 'leave_request',
            'entity_id' => $department->id,
            'new_value' => 'format: ' . $request->format . ', period: ' . $request->period,
            'ip_address' => $request->ip(),
        ]);

        // Return in the requested format
        if ($request->format === 'json') {
            return response()->json($leaveRequests);
        }

        if ($request->format === 'csv') {
            $csv = "Voornaam,Achternaam,Verloftype,Begindatum,Einddatum,Aantal dagen,Status\n";

            foreach ($leaveRequests as $row) {
                $csv .= implode(',', [
                    $row->first_name,
                    $row->last_name,
                    $row->leave_type,
                    $row->start_date,
                    $row->end_date,
                    $row->number_of_days,
                    $row->status,
                ]) . "\n";
            }

            return response($csv, 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="afwezigheid_' . $request->period . '.csv"',
            ]);
        }

        if ($request->format === 'xml') {
            $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<afwezigheidsgegevens>\n";

            foreach ($leaveRequests as $row) {
                $xml .= "  <aanvraag>\n";
                $xml .= "    <voornaam>{$row->first_name}</voornaam>\n";
                $xml .= "    <achternaam>{$row->last_name}</achternaam>\n";
                $xml .= "    <verloftype>{$row->leave_type}</verloftype>\n";
                $xml .= "    <begindatum>{$row->start_date}</begindatum>\n";
                $xml .= "    <einddatum>{$row->end_date}</einddatum>\n";
                $xml .= "    <aantal_dagen>{$row->number_of_days}</aantal_dagen>\n";
                $xml .= "    <status>{$row->status}</status>\n";
                $xml .= "  </aanvraag>\n";
            }

            $xml .= "</afwezigheidsgegevens>";

            return response($xml, 200, [
                'Content-Type' => 'application/xml',
                'Content-Disposition' => 'attachment; filename="afwezigheid_' . $request->period . '.xml"',
            ]);
        }
    }
}
