<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ExportTest extends TestCase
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

        $departmentId = DB::table('departments')->insertGetId([
            'name' => 'Test Department',
            'minimum_presence' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'role_id' => $role->id,
            'department_id' => $departmentId,
            'user_credit_id' => $userCredit->id,
            'first_name' => 'Test',
            'last_name' => 'Manager',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);

        DB::table('departments')->where('id', $departmentId)->update(['manager_id' => $user->id]);

        return $user;
    }

    private function createEmployee(): User
    {
        $role = Role::create([
            'name' => 'Werknemer',
            'send_leave_request' => true,
            'check_leave_request' => false,
            'remove_leave_request' => false,
            'access_audit_page' => false,
        ]);

        $userCredit = \App\Models\UserCredit::create([
            'email' => 'employee@test.nl',
            'password_hash' => bcrypt('password'),
        ]);

        return User::create([
            'role_id' => $role->id,
            'department_id' => null,
            'user_credit_id' => $userCredit->id,
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'remarks' => '',
            'must_change_password' => false,
            'active' => true,
            'employment_start_date' => now()->toDateString(),
        ]);
    }

    public function test_manager_can_export_json(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->getJson('/api/manager/export?format=json&period=month');

        $response->assertStatus(200);
        $response->assertJsonIsArray();
    }

    public function test_manager_can_export_csv(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->get('/api/manager/export?format=csv&period=month');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_manager_can_export_xml(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->get('/api/manager/export?format=xml&period=month');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/xml');
    }

    public function test_employee_cannot_export(): void
    {
        $employee = $this->createEmployee();

        $response = $this->actingAs($employee)->getJson('/api/manager/export?format=json&period=month');

        $response->assertStatus(403);
    }

    public function test_export_logs_to_audit_trail(): void
    {
        $manager = $this->createManager();

        $this->actingAs($manager)->getJson('/api/manager/export?format=json&period=month');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'action' => 'export_afwezigheidsgegevens',
        ]);
    }

    public function test_export_requires_format_and_period(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->getJson('/api/manager/export');

        $response->assertStatus(422);
    }

    public function test_export_rejects_invalid_format(): void
    {
        $manager = $this->createManager();

        $response = $this->actingAs($manager)->getJson('/api/manager/export?format=excel&period=month');

        $response->assertStatus(422);
    }
}
