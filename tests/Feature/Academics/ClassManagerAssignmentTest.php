<?php

namespace Tests\Feature\Academics;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\AcademicSession;
use App\Modules\Academics\Models\AcademicTerm;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Services\ClassPlacement;
use App\Modules\Admissions\Models\Student;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\TenantContext;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Services\ResultConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ClassManagerAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_change_is_scoped_audited_notified_and_keeps_current_term_results(): void
    {
        $f = $this->fixture();
        $before = Result::where('class_arm_id', $f['arm']->id)->orderBy('id')->get(['id', 'status', 'submitted_by'])->toArray();

        $page = $this->actingAs($f['head'])->get(route('academics.class-managers.index'))
            ->assertOk()
            ->assertSee('Assign Class manager')
            ->assertSee('1 Draft, 1 Submitted, 1 Returned')
            ->assertSee('Class managers')
            ->assertDontSee(ClassPlacement::WHOLE_CLASS_NAME);
        $this->assertStringContainsString('name="user_id"', $page->getContent());

        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['arm']->id,
            'user_id' => $f['replacement']->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        app(TenantContext::class)->set($f['school']->id);
        $this->assertSame($f['replacement']->id, $f['arm']->fresh()->form_teacher_user_id);
        $this->assertSame($before, Result::where('class_arm_id', $f['arm']->id)->orderBy('id')->get(['id', 'status', 'submitted_by'])->toArray());
        $audit = AuditLog::where('action', 'class_manager_changed')->sole();
        $this->assertSame($f['head']->id, $audit->user_id);
        $this->assertSame($f['teacher']->id, $audit->metadata['previous_class_manager_user_id']);
        $this->assertSame($f['replacement']->id, $audit->metadata['class_manager_user_id']);
        $this->assertSame(1, Notification::where('user_id', $f['teacher']->id)->where('title', 'Class manager assignment changed')->count());
        $this->assertSame(1, Notification::where('user_id', $f['replacement']->id)->where('title', 'Class manager assignment')->count());

        $attendance = $this->actingAs($f['admin'])->get(route('attendance.index'))->assertOk()
            ->assertSee('Assign Class manager')
            ->assertSee($f['replacement']->name);
        $this->assertStringNotContainsString('name="user_id"', $attendance->getContent());
        $this->assertFalse(Route::has('attendance.form-teachers.store'));
    }

    public function test_assign_and_unassign_support_the_hidden_whole_class_group_without_displaying_it(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['head'])->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['wholeGroup']->id,
            'user_id' => $f['replacement']->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        app(TenantContext::class)->set($f['school']->id);
        $this->assertSame($f['replacement']->id, $f['wholeGroup']->fresh()->form_teacher_user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'class_manager_assigned', 'subject_id' => $f['wholeGroup']->id]);
        $this->assertSame(1, Notification::where('user_id', $f['replacement']->id)->where('title', 'Class manager assignment')->count());

        $this->actingAs($f['head'])->get(route('academics.class-managers.index', ['search' => 'Primary 3']))
            ->assertOk()->assertSee('Primary 3')->assertDontSee(ClassPlacement::WHOLE_CLASS_NAME);
        $this->delete(route('academics.class-managers.destroy', $f['wholeGroup']))
            ->assertRedirect()->assertSessionHasNoErrors();
        app(TenantContext::class)->set($f['school']->id);
        $this->assertNull($f['wholeGroup']->fresh()->form_teacher_user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'class_manager_unassigned', 'subject_id' => $f['wholeGroup']->id]);
        $this->assertSame(1, Notification::where('user_id', $f['replacement']->id)->where('title', 'Class manager assignment changed')->count());
    }

    public function test_head_scope_candidate_rules_and_role_gates_are_enforced_on_direct_requests(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['head'])->get(route('academics.class-managers.index', ['section' => $f['secondary']->id]))->assertForbidden();
        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['outsideArm']->id, 'user_id' => $f['replacement']->id,
        ])->assertForbidden();
        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['arm']->id, 'user_id' => $f['outsideTeacher']->id,
        ])->assertSessionHasErrors('user_id');
        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['arm']->id, 'user_id' => $f['parent']->id,
        ])->assertSessionHasErrors('user_id');
        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['arm']->id, 'user_id' => $f['inactiveTeacher']->id,
        ])->assertSessionHasErrors('user_id');

        $this->actingAs($f['teacher'])->get(route('academics.class-managers.index'))->assertForbidden();
        $this->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['arm']->id, 'user_id' => $f['replacement']->id,
        ])->assertForbidden();
        $this->actingAs($f['bursar'])->get(route('academics.class-managers.index'))->assertForbidden();
        $this->delete(route('academics.class-managers.destroy', $f['arm']))->assertForbidden();

        $this->actingAs($f['admin'])->post(route('academics.class-managers.store'), [
            'class_arm_id' => $f['outsideArm']->id, 'user_id' => $f['replacement']->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        app(TenantContext::class)->set($f['school']->id);
        $this->assertSame($f['replacement']->id, $f['outsideArm']->fresh()->form_teacher_user_id);
    }

    private function fixture(): array
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        foreach (['manage_attendance', 'mark_attendance', 'enter_results', 'view_all_sections'] as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $adminRole = $this->role('School Admin', ['manage_attendance', 'mark_attendance', 'view_all_sections']);
        $headRole = $this->role('Head', ['manage_attendance']);
        $teacherRole = $this->role('Teacher', ['mark_attendance', 'enter_results']);
        $bursarRole = $this->role('Bursar', []);
        $parentRole = $this->role('Parent', []);
        $admin = $this->user('Admin', 'admin-class-manager@example.test', $adminRole);
        $head = $this->user('Head', 'head-class-manager@example.test', $headRole);
        $teacher = $this->user('Current Manager', 'current-manager@example.test', $teacherRole);
        $replacement = $this->user('Replacement Manager', 'replacement-manager@example.test', $teacherRole);
        $outsideTeacher = $this->user('Outside Teacher', 'outside-manager@example.test', $teacherRole);
        $inactiveTeacher = $this->user('Inactive Teacher', 'inactive-manager@example.test', $teacherRole, 'disabled');
        $bursar = $this->user('Bursar', 'bursar-class-manager@example.test', $bursarRole);
        $parent = $this->user('Parent', 'parent-class-manager@example.test', $parentRole);

        $primary = Section::create(['name' => 'Primary', 'head_title' => 'Head Teacher', 'result_entry_mode' => 'class_managers']);
        $secondary = Section::create(['name' => 'Secondary', 'head_title' => 'Principal', 'result_entry_mode' => 'subject_teachers']);
        $head->sections()->attach($primary, ['school_id' => $school->id, 'is_head' => true]);
        $teacher->sections()->attach($primary, ['school_id' => $school->id, 'is_head' => false]);
        $replacement->sections()->attach($primary, ['school_id' => $school->id, 'is_head' => false]);
        $outsideTeacher->sections()->attach($secondary, ['school_id' => $school->id, 'is_head' => false]);
        $inactiveTeacher->sections()->attach($primary, ['school_id' => $school->id, 'is_head' => false]);

        $primaryLevel = AcademicLevel::create(['section_id' => $primary->id, 'name' => 'Primary']);
        $secondaryLevel = AcademicLevel::create(['section_id' => $secondary->id, 'name' => 'Secondary']);
        $class = SchoolClass::create(['academic_level_id' => $primaryLevel->id, 'name' => 'Primary 4']);
        $arm = ClassArm::create(['class_id' => $class->id, 'name' => 'Gold', 'form_teacher_user_id' => $teacher->id]);
        $armlessClass = SchoolClass::create(['academic_level_id' => $primaryLevel->id, 'name' => 'Primary 3']);
        $wholeGroup = app(ClassPlacement::class)->wholeClassGroup($armlessClass);
        $outsideClass = SchoolClass::create(['academic_level_id' => $secondaryLevel->id, 'name' => 'JSS 1']);
        $outsideArm = ClassArm::create(['class_id' => $outsideClass->id, 'name' => 'A']);

        $session = AcademicSession::create(['name' => '2026/2027', 'start_date' => today('Africa/Lagos')->subMonth(), 'end_date' => today('Africa/Lagos')->addMonths(8)]);
        $term = AcademicTerm::create(['session_id' => $session->id, 'name' => 'First Term', 'start_date' => today('Africa/Lagos')->subWeek(), 'end_date' => today('Africa/Lagos')->addMonth()]);
        $subject = Subject::create(['section_id' => $primary->id, 'name' => 'Mathematics']);
        $configuration = app(ResultConfiguration::class);
        $component = $configuration->addComponent($primary->id, 'Exam', 100);
        $scheme = $configuration->addScheme($primary->id, 'Primary scale');
        $configuration->addBand($scheme->id, 0, 100, 'P', 'Pass');
        $template = $configuration->addTemplate('Primary template', $primary->id, null, null, $scheme->id, [$component->id]);
        foreach (['Draft', 'Submitted', 'Rejected'] as $index => $status) {
            $studentUser = User::create(['name' => 'Pupil '.($index + 1), 'email' => "pupil{$index}@class-manager.test", 'password' => 'long-password-here', 'status' => 'active']);
            $student = Student::create(['user_id' => $studentUser->id, 'class_arm_id' => $arm->id, 'admission_date' => today()]);
            Result::create(['student_id' => $student->id, 'class_arm_id' => $arm->id, 'subject_id' => $subject->id, 'term_id' => $term->id, 'result_template_id' => $template->id, 'status' => $status, 'submitted_by' => $teacher->id]);
        }

        return compact('school', 'admin', 'head', 'teacher', 'replacement', 'outsideTeacher', 'inactiveTeacher', 'bursar', 'parent', 'primary', 'secondary', 'arm', 'wholeGroup', 'outsideArm');
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::create(['name' => $name]);
        $role->permissions()->attach(Permission::whereIn('name', $permissions)->pluck('id'));

        return $role;
    }

    private function user(string $name, string $email, Role $role, string $status = 'active'): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'long-password-here', 'status' => $status]);
        $user->roles()->attach($role);

        return $user;
    }
}
