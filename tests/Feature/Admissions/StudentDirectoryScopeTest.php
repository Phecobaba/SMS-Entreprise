<?php

namespace Tests\Feature\Admissions;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Admissions\Models\Student;
use App\Modules\Assignments\Models\ParentProfile;
use App\Modules\Assignments\Models\ParentStudent;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AppNavigation;
use App\Modules\Core\Services\DefaultRoleCatalog;
use App\Modules\Core\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDirectoryScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_student_list_search_filters_and_records_are_section_scoped(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['head'])->get(route('students.index'))
            ->assertOk()->assertSee('Primary Pupil')->assertDontSee('Secondary Pupil')
            ->assertDontSee('Add student')->assertDontSee('Import students');
        $this->get(route('students.index', ['search' => 'Secondary']))
            ->assertOk()->assertDontSee('Secondary Pupil');
        $this->get(route('students.index', ['status' => Student::STATUS_GRADUATED]))
            ->assertOk()->assertDontSee('Secondary Pupil');
        $this->get(route('students.index', ['class' => $f['secondaryClass']->id]))
            ->assertOk()->assertDontSee('Secondary Pupil');
        $this->get(route('students.index', ['section' => $f['secondary']->id]))->assertForbidden();
        $this->get(route('students.show', $f['primaryStudent']))->assertOk()->assertSee('Primary Pupil');
        $this->get(route('students.show', $f['secondaryStudent']))->assertNotFound();

        $this->get(route('students.create'))->assertForbidden();
        $this->get(route('students.imports.create'))->assertForbidden();
        $this->put(route('students.update', $f['primaryStudent']), [])->assertForbidden();
        $this->post(route('students.reset', $f['primaryStudent']))->assertForbidden();

        app(TenantContext::class)->set($f['school']->id);
        $items = app(AppNavigation::class)->items($f['head']);
        $this->assertContains('Students', collect($items)->pluck('label')->all());
        $this->assertSame(['Home', 'Results', 'Attendance', 'Students'], collect(app(AppNavigation::class)->mobileItems($f['head']))->pluck('mobile_label')->all());
    }

    public function test_admin_filters_are_tenant_scoped_and_parent_account_chips_are_server_side(): void
    {
        $f = $this->fixture();
        app(TenantContext::class)->set($f['school']->id);
        $neverUser = $this->user('Never Parent', 'Parent', false);
        $never = ParentProfile::create(['user_id' => $neverUser->id]);
        ParentStudent::create(['parent_id' => $never->id, 'student_id' => $f['primaryStudent']->id]);
        $signedInUser = $this->user('Signed Parent', 'Parent');
        $signedInUser->update(['last_signed_in_at' => now()]);
        $signed = ParentProfile::create(['user_id' => $signedInUser->id]);
        ParentStudent::create(['parent_id' => $signed->id, 'student_id' => $f['primaryStudent']->id]);

        $this->actingAs($f['admin'])->get(route('parents.index', ['status' => 'never']))
            ->assertOk()->assertSee('Never Parent')->assertDontSee('Signed Parent');
        $this->get(route('parents.index', ['status' => 'unconfirmed']))
            ->assertOk()->assertSee('Never Parent')->assertDontSee('Signed Parent');
        $this->get(route('parents.index', ['status' => 'forged']))->assertSessionHasErrors('status');

        $other = School::create(['name' => 'Other School']);
        app(TenantContext::class)->set($other->id);
        app(DefaultRoleCatalog::class)->provision();
        $foreignUser = $this->user('Foreign Pupil', 'Student');
        $foreignSection = Section::create(['name' => 'Foreign Section', 'head_title' => 'Head']);
        $foreignLevel = AcademicLevel::create(['section_id' => $foreignSection->id, 'name' => 'Foreign Level']);
        $foreignClass = SchoolClass::create(['academic_level_id' => $foreignLevel->id, 'name' => 'Foreign Class']);
        $foreignArm = ClassArm::create(['class_id' => $foreignClass->id, 'name' => 'A']);
        $foreignStudent = Student::create(['user_id' => $foreignUser->id, 'class_arm_id' => $foreignArm->id, 'admission_date' => today()]);

        app(TenantContext::class)->set($f['school']->id);
        $response = $this->actingAs($f['admin'])->get(route('students.index', ['search' => 'Foreign Pupil']))
            ->assertOk();
        $this->assertStringNotContainsString(route('students.show', $foreignStudent), $response->getContent());
    }

    public function test_head_permission_migration_is_idempotent_and_grants_only_student_view(): void
    {
        $school = School::create(['name' => 'Existing School']);
        app(TenantContext::class)->set($school->id);
        $head = Role::create(['name' => 'Head']);
        $custom = Permission::create(['name' => 'custom_existing_permission']);
        $head->permissions()->attach($custom);

        $migration = require app_path('Modules/Core/Database/Migrations/2026_11_23_000200_grant_head_student_view.php');
        $migration->up();
        $migration->up();

        $this->assertEqualsCanonicalizing(
            ['custom_existing_permission', 'view_students'],
            $head->fresh()->permissions()->pluck('name')->all(),
        );
        $this->assertSame(1, $head->fresh()->permissions()->where('name', 'view_students')->count());
    }

    private function fixture(): array
    {
        $school = School::create(['name' => 'Directory School']);
        app(TenantContext::class)->set($school->id);
        app(DefaultRoleCatalog::class)->provision();
        $admin = $this->user('Directory Admin', 'School Admin');
        $head = $this->user('Primary Head', 'Head');
        [$primary, $primaryClass, $primaryArm] = $this->placement('Primary School', 'Primary 4');
        [$secondary, $secondaryClass, $secondaryArm] = $this->placement('Secondary School', 'JSS 1');
        $primary->heads()->attach($head, ['school_id' => $school->id]);
        $primaryStudent = Student::create(['user_id' => $this->user('Primary Pupil', 'Student')->id, 'class_arm_id' => $primaryArm->id, 'status' => Student::STATUS_ACTIVE, 'admission_date' => today()]);
        $secondaryStudent = Student::create(['user_id' => $this->user('Secondary Pupil', 'Student')->id, 'class_arm_id' => $secondaryArm->id, 'status' => Student::STATUS_GRADUATED, 'admission_date' => today()]);

        return compact('school', 'admin', 'head', 'primary', 'secondary', 'primaryClass', 'secondaryClass', 'primaryStudent', 'secondaryStudent');
    }

    private function placement(string $sectionName, string $className): array
    {
        $section = Section::create(['name' => $sectionName, 'head_title' => 'Head']);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => $className]);
        $class = SchoolClass::create(['academic_level_id' => $level->id, 'name' => $className]);

        return [$section, $class, ClassArm::create(['class_id' => $class->id, 'name' => 'A'])];
    }

    private function user(string $name, string $role, bool $confirmed = true): User
    {
        $user = User::create([
            'name' => $name,
            'username' => str($name)->slug('.'),
            'email' => str($name)->slug('.').'@example.test',
            'email_verified_at' => $confirmed ? now() : null,
            'password' => 'long-password-here',
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->roles()->attach(Role::where('name', $role)->firstOrFail());

        return $user;
    }
}
