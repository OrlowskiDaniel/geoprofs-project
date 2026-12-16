<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use App\Models\NotificationType;
use App\Console\Commands\SendPendingLeaveReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private function createTestData(): array
    {
        $managerRole = Role::create([
            'name' => 'Manager',
            'send_leave_request' => true,
            'check_leave_request' => true,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $employeeRole = Role::create([
            'name' => 'Werknemer',
            'send_leave_request' => true,
            'check_leave_request' => false,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $departmentId = DB::table('departments')->insertGetId([
            'name' => 'Test Dept',
            'minimum_presence' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $managerCredit = \App\Models\UserCredit::create(['email' => 'mgr@test.nl', 'password_hash' => bcrypt('password')]);
        $manager = User::create([
            'role_id' => $managerRole->id,
            'department_id' => $departmentId,
            'user_credit_id' => $managerCredit->id,
            'first_name' => 'Manager',
            'last_name' => 'Test',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);

        DB::table('departments')->where('id', $departmentId)->update(['manager_id' => $manager->id]);

        $employeeCredit = \App\Models\UserCredit::create(['email' => 'emp@test.nl', 'password_hash' => bcrypt('password')]);
        $employee = User::create([
            'role_id' => $employeeRole->id,
            'department_id' => $departmentId,
            'user_credit_id' => $employeeCredit->id,
            'first_name' => 'Employee',
            'last_name' => 'Test',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);

        DB::table('leave_types')->insert(['name' => 'Verlofaanvraag', 'payroll_effect' => 'geen', 'deducts_from_balance' => false, 'active' => true]);
        DB::table('leave_statuses')->insert(['name' => 'In behandeling']);
        DB::table('leave_statuses')->insert(['name' => 'Goedgekeurd']);
        NotificationType::create(['name' => 'Herinnering']);
        NotificationType::create(['name' => 'Goedgekeurd']);

        return [$manager, $employee];
    }

    public function test_reminder_created_for_pending_request_starting_tomorrow(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');
        $pendingStatusId = DB::table('leave_statuses')->where('name', 'In behandeling')->value('id');

        DB::table('leave_requests')->insert([
            'user_id' => $employee->id,
            'leave_type_id' => $verlofTypeId,
            'status_id' => $pendingStatusId,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Vakantie',
            'number_of_days' => 2,
            'personal_leave' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('reminders:send');

        $this->assertDatabaseHas('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }

    public function test_no_duplicate_reminders(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');
        $pendingStatusId = DB::table('leave_statuses')->where('name', 'In behandeling')->value('id');

        DB::table('leave_requests')->insert([
            'user_id' => $employee->id,
            'leave_type_id' => $verlofTypeId,
            'status_id' => $pendingStatusId,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Vakantie',
            'number_of_days' => 2,
            'personal_leave' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('reminders:send');
        $this->artisan('reminders:send');

        $this->assertEquals(1, DB::table('notifications')->where('receiver_id', $manager->id)->count());
    }

    public function test_no_reminder_for_request_not_starting_tomorrow(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');
        $pendingStatusId = DB::table('leave_statuses')->where('name', 'In behandeling')->value('id');

        DB::table('leave_requests')->insert([
            'user_id' => $employee->id,
            'leave_type_id' => $verlofTypeId,
            'status_id' => $pendingStatusId,
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
            'reason' => 'Vakantie',
            'number_of_days' => 2,
            'personal_leave' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('reminders:send');

        $this->assertDatabaseMissing('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }
}
