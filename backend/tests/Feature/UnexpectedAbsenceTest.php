<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use App\Models\NotificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;

class UnexpectedAbsenceTest extends TestCase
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

        // Create leave types
        DB::table('leave_types')->insert([
            ['name' => 'Ziekmelding', 'payroll_effect' => 'verzekering', 'deducts_from_balance' => false, 'active' => true],
            ['name' => 'Verlofaanvraag', 'payroll_effect' => 'geen', 'deducts_from_balance' => true, 'active' => true],
            ['name' => 'Persoonlijke dag', 'payroll_effect' => 'salaris', 'deducts_from_balance' => true, 'active' => true],
        ]);

        // Create leave status
        DB::table('leave_statuses')->insert(['name' => 'In behandeling']);

        // Create notification types
        NotificationType::create(['name' => 'Onvoorziene afwezigheid Ziekmelding']);
        NotificationType::create(['name' => 'Onvoorziene afwezigheid Verlofaanvraag']);
        NotificationType::create(['name' => 'Onvoorziene afwezigheid Persoonlijke dag']);

        // Create leave balance for employee
        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');
        $persoonlijkTypeId = DB::table('leave_types')->where('name', 'Persoonlijke dag')->value('id');
        DB::table('leave_balances')->insert([
            ['user_id' => $employee->id, 'leave_type_id' => $verlofTypeId, 'year' => now()->year, 'days_per_year' => 30, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $employee->id, 'leave_type_id' => $persoonlijkTypeId, 'year' => now()->year, 'days_per_year' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return [$manager, $employee];
    }

    public function test_ziekmelding_always_creates_notification(): void
    {
        [$manager, $employee] = $this->createTestData();

        $ziekTypeId = DB::table('leave_types')->where('name', 'Ziekmelding')->value('id');

        $this->actingAs($employee)->postJson('/api/leave-requests', [
            'leave_type_id' => $ziekTypeId,
            'start_date' => now()->addMonths(2)->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'reason' => 'Ziek',
            'number_of_days' => 1,
            'personal_leave' => false,
        ]);

        $this->assertDatabaseHas('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }

    public function test_verlofaanvraag_within_2_weeks_creates_notification(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');

        $this->actingAs($employee)->postJson('/api/leave-requests', [
            'leave_type_id' => $verlofTypeId,
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
            'reason' => 'Vakantie',
            'number_of_days' => 2,
            'personal_leave' => false,
        ]);

        $this->assertDatabaseHas('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }

    public function test_verlofaanvraag_over_3_weeks_does_not_create_notification(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');

        $this->actingAs($employee)->postJson('/api/leave-requests', [
            'leave_type_id' => $verlofTypeId,
            'start_date' => now()->addDays(25)->toDateString(),
            'end_date' => now()->addDays(26)->toDateString(),
            'reason' => 'Vakantie ver weg',
            'number_of_days' => 2,
            'personal_leave' => false,
        ]);

        $this->assertDatabaseMissing('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }

    public function test_past_date_does_not_create_notification(): void
    {
        [$manager, $employee] = $this->createTestData();

        $verlofTypeId = DB::table('leave_types')->where('name', 'Verlofaanvraag')->value('id');

        $this->actingAs($employee)->postJson('/api/leave-requests', [
            'leave_type_id' => $verlofTypeId,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDays(4)->toDateString(),
            'reason' => 'Oud',
            'number_of_days' => 2,
            'personal_leave' => false,
        ]);

        $this->assertDatabaseMissing('notifications', [
            'receiver_id' => $manager->id,
        ]);
    }

    public function test_unexpected_absence_logged_in_audit_trail(): void
    {
        [$manager, $employee] = $this->createTestData();

        $ziekTypeId = DB::table('leave_types')->where('name', 'Ziekmelding')->value('id');

        $this->actingAs($employee)->postJson('/api/leave-requests', [
            'leave_type_id' => $ziekTypeId,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'reason' => 'Ziek',
            'number_of_days' => 1,
            'personal_leave' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $employee->id,
            'action' => 'onvoorziene_afwezigheid',
        ]);
    }
}
