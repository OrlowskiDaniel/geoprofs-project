<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningTest extends TestCase
{
    use RefreshDatabase;

    private function createManager(): User
    {
        $role = Role::create([
            'name' => 'Manager',
            'send_leave_request' => true,
            'check_leave_request' => true,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $userCredit = \App\Models\UserCredit::create([
            'email' => 'manager@test.nl',
            'password_hash' => bcrypt('password'),
        ]);

        $department = \Illuminate\Support\Facades\DB::table('departments')->insertGetId([
            'name' => 'Test Department',
            'minimum_presence' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'role_id' => $role->id,
            'department_id' => $department,
            'user_credit_id' => $userCredit->id,
            'first_name' => 'Test',
            'last_name' => 'Manager',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);

        \Illuminate\Support\Facades\DB::table('departments')
            ->where('id', $department)
            ->update(['manager_id' => $user->id]);

        return $user;
    }

    private function createEmployee(int $departmentId): User
    {
        $role = Role::where('name', 'Werknemer')->first() ?? Role::create([
            'name' => 'Werknemer',
            'send_leave_request' => true,
            'check_leave_request' => false,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $userCredit = \App\Models\UserCredit::create([
            'email' => 'employee' . rand(1, 9999) . '@test.nl',
            'password_hash' => bcrypt('password'),
        ]);

        return User::create([
            'role_id' => $role->id,
            'department_id' => $departmentId,
            'user_credit_id' => $userCredit->id,
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);
    }

    public function test_manager_can_get_planning(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->getJson('/api/manager/planning?date=2026-11-01');

        $response->assertStatus(200);
        $response->assertJsonStructure(['department', 'days']);
    }

    public function test_employee_cannot_access_planning(): void
    {
        $manager = $this->createManager();
        $departmentId = \Illuminate\Support\Facades\DB::table('departments')->where('manager_id', $manager->id)->value('id');
        $employee = $this->createEmployee($departmentId);

        $response = $this->actingAs($employee)->getJson('/api/manager/planning?date=2026-11-01');

        $response->assertStatus(403);
    }

    public function test_planning_requires_date_param(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->getJson('/api/manager/planning');

        $response->assertStatus(422);
    }

    public function test_manager_without_department_gets_403(): void
    {
        $role = Role::create([
            'name' => 'Manager2',
            'send_leave_request' => true,
            'check_leave_request' => true,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $userCredit = \App\Models\UserCredit::create([
            'email' => 'nodept@test.nl',
            'password_hash' => bcrypt('password'),
        ]);

        $manager = User::create([
            'role_id' => $role->id,
            'department_id' => null,
            'user_credit_id' => $userCredit->id,
            'first_name' => 'No',
            'last_name' => 'Dept',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($manager)->getJson('/api/manager/planning?date=2026-11-01');

        $response->assertStatus(403);
    }
}
