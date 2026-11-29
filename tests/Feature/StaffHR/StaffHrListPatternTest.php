<?php

namespace Tests\Feature\StaffHR;

use App\Modules\Academics\Models\Section;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\TenantContext;
use App\Modules\StaffHR\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffHrListPatternTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_filters_are_server_side_tenant_scoped_and_ignore_forged_values(): void
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);

        $permission = Permission::firstOrCreate(['name' => 'manage_staff_records']);
        $managerRole = Role::create(['name' => 'School Admin']);
        $managerRole->permissions()->attach($permission);
        $teacherRole = Role::create(['name' => 'Teacher']);
        $bursarRole = Role::create(['name' => 'Bursar']);
        $primary = Section::create(['name' => 'Primary', 'head_title' => 'Head Teacher']);
        $secondary = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);

        $admin = $this->user('Admin Ada');
        $admin->roles()->attach($managerRole);
        $alice = $this->staff('Alice Teacher', $teacherRole, $primary);
        $brenda = $this->staff('Brenda Bursar', $bursarRole, $secondary);
        $disabled = $this->staff('Disabled Teacher', $teacherRole, $primary, userStatus: User::STATUS_DISABLED);
        $exited = $this->staff('Exited Teacher', $teacherRole, $primary, staffStatus: 'Resigned');
        $names = ['alice' => 'Alice Teacher', 'brenda' => 'Brenda Bursar', 'disabled' => 'Disabled Teacher', 'exited' => 'Exited Teacher'];

        $otherSchool = School::create(['name' => 'Other School']);
        app(TenantContext::class)->set($otherSchool->id);
        $otherRole = Role::create(['name' => 'Teacher']);
        $otherSection = Section::create(['name' => 'Primary', 'head_title' => 'Head']);
        $this->staff('Other School Teacher', $otherRole, $otherSection);
        app(TenantContext::class)->set($school->id);

        $this->actingAs($admin)->get(route('staff.index', ['q' => 'Alice', 'status' => 'active']))
            ->assertOk()->assertSee($names['alice'])->assertDontSee($names['brenda'])->assertDontSee('Other School Teacher');
        $this->get(route('staff.index', ['role' => $teacherRole->id, 'section' => $primary->id, 'status' => 'disabled']))
            ->assertOk()->assertSee($names['disabled'])->assertDontSee($names['alice']);
        $this->get(route('staff.index', ['status' => 'exited']))
            ->assertOk()->assertSee($names['exited'])->assertDontSee($names['alice']);

        $this->get(route('staff.index', ['status' => 'forged', 'role' => 999999, 'section' => 999999]))
            ->assertOk()->assertSee($names['alice'])->assertSee($names['brenda'])->assertDontSee($names['disabled']);
        $this->get(route('staff.index'))
            ->assertOk()->assertSee($names['alice'])->assertSee($names['brenda'])->assertDontSee('Other School Teacher');
    }

    private function user(string $name, string $status = User::STATUS_ACTIVE): User
    {
        return User::create([
            'name' => $name,
            'email' => str($name)->slug().'@staff-list.test',
            'password' => 'long-password-here',
            'status' => $status,
        ]);
    }

    private function staff(string $name, Role $role, Section $section, string $userStatus = User::STATUS_ACTIVE, string $staffStatus = 'Active'): Staff
    {
        $user = $this->user($name, $userStatus);
        $user->roles()->attach($role);
        $user->sections()->attach($section, ['school_id' => app(TenantContext::class)->id(), 'is_head' => false]);

        return Staff::create([
            'user_id' => $user->id,
            'role_title' => $role->name,
            'employment_date' => today(),
            'contract_type' => 'Permanent',
            'status' => $staffStatus,
        ]);
    }
}
