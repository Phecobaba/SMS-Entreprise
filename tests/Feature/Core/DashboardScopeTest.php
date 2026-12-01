<?php

namespace Tests\Feature\Core;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\AcademicSession;
use App\Modules\Academics\Models\AcademicTerm;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Models\TeacherSubjectAssignment;
use App\Modules\Admissions\Models\AdmissionOffer;
use App\Modules\Admissions\Models\Candidate;
use App\Modules\Admissions\Models\Student;
use App\Modules\Attendance\Models\AttendanceAlert;
use App\Modules\Core\Models\Permission;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\DashboardOverview;
use App\Modules\Core\TenantContext;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\Invoice;
use App\Modules\Results\Models\GradingScheme;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Models\ResultTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_dashboard_cannot_show_another_section_including_edited_ids_or_query_strings(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['head'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Primary School')
            ->assertSee('Primary 5 Gold')
            ->assertDontSee('JS1 Blue');
        $this->get(route('dashboard', ['section' => $f['secondary']->id]))->assertForbidden();
        $this->post(route('results.approve', $f['secondaryResult']))->assertForbidden();
        $this->get(route('attendance.alerts'))
            ->assertOk()->assertSee('Primary 5 Gold')->assertDontSee('JS1 Blue');
    }

    public function test_all_equals_the_sum_of_sections_for_additive_dashboard_figures(): void
    {
        $f = $this->fixture();
        $overview = app(DashboardOverview::class);
        $admin = $f['admin']->load('roles.permissions');
        $all = $overview->for($admin);
        $primary = $overview->for($admin, sectionId: $f['primary']->id, section: $f['primary']);
        $secondary = $overview->for($admin, sectionId: $f['secondary']->id, section: $f['secondary']);

        foreach (['students', 'approval_count', 'offers_count', 'outstanding_kobo'] as $figure) {
            $this->assertSame($all[$figure], $primary[$figure] + $secondary[$figure], $figure);
        }
        $this->assertCount(2, $all['approvals']);
        $this->assertSame(['Submitted'], collect($all['approvals'])->pluck('status')->unique()->values()->all());
        $this->assertSame(
            $all['attendance']['alerts_count'],
            $primary['attendance']['alerts_count'] + $secondary['attendance']['alerts_count'],
        );
    }

    public function test_teachers_assigned_counts_distinct_people_in_each_scope(): void
    {
        $f = $this->fixture();
        $overview = app(DashboardOverview::class);
        $admin = $f['admin']->load('roles.permissions');

        $this->assertSame(2, $overview->for($admin)['teachers']);
        $this->assertSame(1, $overview->for($admin, sectionId: $f['primary']->id, section: $f['primary'])['teachers']);
        $this->assertSame(2, $overview->for($admin, sectionId: $f['secondary']->id, section: $f['secondary'])['teachers']);
    }

    public function test_head_without_a_section_sees_only_the_not_assigned_state(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['unassignedHead'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee("You haven't been assigned to a section yet", false)
            ->assertDontSee('Teachers assigned')
            ->assertDontSee('Results awaiting approval');
        $this->get(route('attendance.alerts'))
            ->assertOk()
            ->assertSee("You haven't been assigned to a section yet", false)
            ->assertDontSee('Primary 5 Gold')
            ->assertDontSee('JS1 Blue');
    }

    public function test_a_teaching_head_with_only_an_ordinary_section_link_sees_the_not_assigned_state(): void
    {
        $f = $this->fixture();
        $classSubject = ClassSubject::whereHas(
            'schoolClass.level',
            fn ($level) => $level->where('section_id', $f['primary']->id),
        )->firstOrFail();

        $f['unassignedHead']->roles()->attach($f['teacherRole']);
        $f['unassignedHead']->sections()->attach($f['primary']->id, [
            'school_id' => $f['school']->id,
            'is_head' => false,
        ]);
        TeacherSubjectAssignment::create([
            'user_id' => $f['unassignedHead']->id,
            'class_id' => $classSubject->class_id,
            'subject_id' => $classSubject->subject_id,
        ]);

        $this->actingAs($f['unassignedHead'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee("You haven't been assigned to a section yet", false)
            ->assertDontSee('Teachers assigned');
    }

    public function test_live_result_attention_is_role_scoped_linked_and_hidden_at_zero(): void
    {
        $f = $this->fixture();

        $admin = $this->actingAs($f['admin'])->get(route('dashboard'));
        $admin->assertOk()
            ->assertSee('2 submitted results waiting for approval')
            ->assertSee('aria-label="Items waiting, 2"', false)
            ->assertSee(route('results.index', absolute: false), false);
        preg_match('/<aside class="oak-sidebar".*?<\/aside>/s', $admin->getContent(), $sidebar);
        $this->assertStringNotContainsString('submitted results waiting for approval', $sidebar[0] ?? '');
        $this->actingAs($f['admin'])->get(route('notifications.index'))
            ->assertOk()->assertSee('data-live-result-attention', false)->assertSee('2 submitted results waiting for approval');

        app(TenantContext::class)->set($f['school']->id);
        Notification::create(['user_id' => $f['admin']->id, 'channel' => 'In App', 'title' => 'Stored', 'body' => 'Stored unread']);
        $this->app->forgetScopedInstances();
        $this->actingAs($f['admin'])->get(route('dashboard'))->assertSee('aria-label="Items waiting, 3"', false);

        $this->actingAs($f['head'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 submitted result waiting for approval')
            ->assertSee('aria-label="Items waiting, 1"', false)
            ->assertDontSee('2 submitted results waiting for approval');
        $this->get(route('results.show', $f['secondaryResult']))->assertForbidden();

        app(TenantContext::class)->set($f['school']->id);
        $this->actingAs($f['teacher'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 result returned for correction')
            ->assertSee('aria-label="Items waiting, 1"', false)
            ->assertSee(route('results.show', $f['rejectedResult'], false), false);
        app(TenantContext::class)->set($f['school']->id);
        $secondRejected = Result::create([
            'student_id' => $f['secondSecondaryStudent']->id,
            'class_arm_id' => $f['rejectedResult']->class_arm_id,
            'subject_id' => $f['rejectedResult']->subject_id,
            'term_id' => $f['rejectedResult']->term_id,
            'result_template_id' => $f['rejectedResult']->result_template_id,
            'status' => 'Rejected',
            'submitted_by' => $f['teacher']->id,
            'rejection_reason' => 'Check the total.',
        ]);
        $this->app->forgetScopedInstances();
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('2 results returned for correction')
            ->assertSee('aria-label="Items waiting, 2"', false);
        $this->get(route('results.index', ['status' => 'Rejected']))
            ->assertOk()
            ->assertSee('Returned results')
            ->assertSee($f['rejectedResult']->rejection_reason)
            ->assertSee($secondRejected->rejection_reason);

        app(TenantContext::class)->set($f['school']->id);
        $quietTeacher = $this->user('Quiet Teacher');
        $quietTeacher->roles()->attach($f['teacherRole']);
        $this->actingAs($quietTeacher)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('returned for correction')
            ->assertDontSee('aria-label="Items waiting,', false);
    }

    public function test_phone_header_uses_accessible_logo_without_adjacent_school_name(): void
    {
        $f = $this->fixture();
        $f['school']->update(['name' => 'Oakfield International Schools Early Years Primary Secondary']);

        $response = $this->actingAs($f['admin'])->get(route('dashboard'))->assertOk();
        preg_match('/<header class="oak-header".*?<\/header>/s', $response->getContent(), $header);

        $this->assertStringContainsString('class="oak-brand-mark"', $header[0] ?? '');
        $this->assertStringContainsString('alt="Oakfield International School"', $header[0] ?? '');
        $this->assertStringNotContainsString('Oakfield International Schools Early Years Primary Secondary', $header[0] ?? '');
    }

    public function test_dashboard_explanatory_tooltips_are_limited_to_admin_and_head(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['admin'])->get(route('dashboard'))->assertOk()->assertSee('oak-tooltip', false);
        $this->actingAs($f['head'])->get(route('dashboard'))->assertOk()->assertSee('oak-tooltip', false);
        $this->actingAs($f['teacher'])->get(route('dashboard'))->assertOk()->assertDontSee('oak-tooltip', false);
    }

    public function test_teacher_dashboard_uses_assigned_pupils_and_switches_to_class_manager_cards(): void
    {
        $f = $this->fixture();

        $subjectTeacher = $this->actingAs($f['teacher'])->get(route('dashboard'))->assertOk();
        $subjectTeacher->assertSee('Pupils I teach')->assertSee('>2</strong>', false)
            ->assertSee('Subjects to finish')->assertSee('Approved so far')
            ->assertDontSee('Attendance today')->assertDontSee('Primary Learner');

        app(TenantContext::class)->set($f['school']->id);
        $f['secondaryArm']->update(['form_teacher_user_id' => $f['teacher']->id]);
        $this->app->forgetScopedInstances();
        $manager = $this->actingAs($f['teacher'])->get(route('dashboard'))->assertOk();
        $manager->assertSee('My class')->assertSee('Attendance today')->assertSee('To finish')
            ->assertDontSee('Pupils I teach');
    }

    private function fixture(): array
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);

        $permissions = collect([
            'view_dashboard', 'view_all_sections', 'approve_results', 'view_attendance_alerts',
            'manage_attendance', 'manage_payments', 'enter_results', 'mark_attendance',
        ])->mapWithKeys(fn (string $name) => [$name => Permission::firstOrCreate(['name' => $name])]);
        $adminRole = Role::create(['name' => 'School Admin']);
        $adminRole->permissions()->attach($permissions->pluck('id'));
        $headRole = Role::create(['name' => 'Head']);
        $headRole->permissions()->attach($permissions->only([
            'view_dashboard', 'approve_results', 'view_attendance_alerts', 'manage_attendance',
        ])->pluck('id'));
        $teacherRole = Role::create(['name' => 'Teacher']);
        $teacherRole->permissions()->attach($permissions->only(['view_dashboard', 'enter_results', 'mark_attendance'])->pluck('id'));

        $admin = $this->user('Admin');
        $head = $this->user('Primary Head');
        $unassignedHead = $this->user('Unassigned Head');
        $admin->roles()->attach($adminRole);
        $head->roles()->attach($headRole);
        $unassignedHead->roles()->attach($headRole);

        $primary = Section::create(['name' => 'Primary School', 'head_title' => 'Head Teacher']);
        $secondary = Section::create(['name' => 'Secondary School', 'head_title' => 'Principal']);
        $primary->heads()->attach($head, ['school_id' => $school->id]);
        $primaryLevel = AcademicLevel::create(['section_id' => $primary->id, 'name' => 'Primary']);
        $secondaryLevel = AcademicLevel::create(['section_id' => $secondary->id, 'name' => 'Junior Secondary']);
        $primaryClass = SchoolClass::create(['academic_level_id' => $primaryLevel->id, 'name' => 'Primary 5']);
        $secondaryClass = SchoolClass::create(['academic_level_id' => $secondaryLevel->id, 'name' => 'JS1']);
        $primaryArm = ClassArm::create(['class_id' => $primaryClass->id, 'name' => 'Gold']);
        $secondaryArm = ClassArm::create(['class_id' => $secondaryClass->id, 'name' => 'Blue']);

        $primaryStudent = $this->student('Primary Learner', $primaryArm);
        $secondaryStudent = $this->student('Secondary Learner', $secondaryArm);
        $secondSecondaryStudent = $this->student('Second Secondary Learner', $secondaryArm);
        $subject = Subject::create(['section_id' => $primary->id, 'name' => 'Mathematics']);
        $secondarySubject = Subject::create(['section_id' => $secondary->id, 'name' => 'Mathematics']);
        $rejectedSubject = Subject::create(['section_id' => $secondary->id, 'name' => 'English']);
        ClassSubject::create(['class_id' => $primaryClass->id, 'subject_id' => $subject->id]);
        ClassSubject::create(['class_id' => $secondaryClass->id, 'subject_id' => $secondarySubject->id]);
        ClassSubject::create(['class_id' => $secondaryClass->id, 'subject_id' => $rejectedSubject->id]);
        $teacherOne = $this->user('Shared Teacher');
        $teacherTwo = $this->user('Secondary Teacher');
        $teacherTwo->roles()->attach($teacherRole);
        TeacherSubjectAssignment::create(['user_id' => $teacherOne->id, 'class_id' => $primaryClass->id, 'subject_id' => $subject->id]);
        TeacherSubjectAssignment::create(['user_id' => $teacherOne->id, 'class_id' => $secondaryClass->id, 'subject_id' => $secondarySubject->id]);
        TeacherSubjectAssignment::create(['user_id' => $teacherTwo->id, 'class_id' => $secondaryClass->id, 'subject_id' => $secondarySubject->id]);
        TeacherSubjectAssignment::create(['user_id' => $teacherTwo->id, 'class_id' => $secondaryClass->id, 'subject_id' => $rejectedSubject->id]);

        $session = AcademicSession::create(['name' => '2026/2027', 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(8)]);
        $term = AcademicTerm::create(['session_id' => $session->id, 'name' => 'First Term', 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(2)]);
        $primaryScheme = GradingScheme::create(['section_id' => $primary->id, 'name' => 'Default']);
        $secondaryScheme = GradingScheme::create(['section_id' => $secondary->id, 'name' => 'Default']);
        $primaryTemplate = ResultTemplate::create(['section_id' => $primary->id, 'academic_level_id' => $primaryLevel->id, 'grading_scheme_id' => $primaryScheme->id, 'name' => 'Primary', 'scope_key' => 'level:'.$primaryLevel->id]);
        $secondaryTemplate = ResultTemplate::create(['section_id' => $secondary->id, 'academic_level_id' => $secondaryLevel->id, 'grading_scheme_id' => $secondaryScheme->id, 'name' => 'Secondary', 'scope_key' => 'level:'.$secondaryLevel->id]);
        Result::create(['student_id' => $primaryStudent->id, 'class_arm_id' => $primaryArm->id, 'subject_id' => $subject->id, 'term_id' => $term->id, 'result_template_id' => $primaryTemplate->id, 'status' => 'Submitted', 'submitted_by' => $teacherOne->id]);
        $secondaryResult = Result::create(['student_id' => $secondaryStudent->id, 'class_arm_id' => $secondaryArm->id, 'subject_id' => $secondarySubject->id, 'term_id' => $term->id, 'result_template_id' => $secondaryTemplate->id, 'status' => 'Submitted', 'submitted_by' => $teacherTwo->id]);
        $rejectedResult = Result::create(['student_id' => $secondaryStudent->id, 'class_arm_id' => $secondaryArm->id, 'subject_id' => $rejectedSubject->id, 'term_id' => $term->id, 'result_template_id' => $secondaryTemplate->id, 'status' => 'Rejected', 'submitted_by' => $teacherTwo->id, 'rejection_reason' => 'Correct the exam score.']);

        AttendanceAlert::create(['class_arm_id' => $primaryArm->id, 'date' => today('Africa/Lagos'), 'session' => 'Morning', 'resolved' => false]);
        AttendanceAlert::create(['class_arm_id' => $secondaryArm->id, 'date' => today('Africa/Lagos'), 'session' => 'Afternoon', 'resolved' => false]);
        $this->pendingOffer('Primary Candidate', $primaryLevel, $admin);
        $this->pendingOffer('Secondary Candidate', $secondaryLevel, $admin);
        Invoice::create(['student_id' => $primaryStudent->id, 'term_id' => $term->id, 'purpose' => 'Tuition', 'amount_kobo' => 100000, 'due_date' => today(), 'status' => 'Unpaid', 'created_by' => $admin->id]);
        Invoice::create(['student_id' => $secondaryStudent->id, 'term_id' => $term->id, 'purpose' => 'Tuition', 'amount_kobo' => 200000, 'due_date' => today(), 'status' => 'Unpaid', 'created_by' => $admin->id]);

        return compact('school', 'admin', 'head', 'unassignedHead', 'primary', 'secondary', 'secondaryResult', 'rejectedResult', 'teacherRole', 'secondaryArm') + [
            'teacher' => $teacherTwo,
            'secondSecondaryStudent' => $secondSecondaryStudent,
        ];
    }

    private function user(string $name): User
    {
        return User::create(['name' => $name, 'email' => str($name)->slug().'@dashboard.test', 'password' => 'long-password-here', 'status' => 'active']);
    }

    private function student(string $name, ClassArm $arm): Student
    {
        return Student::create(['user_id' => $this->user($name)->id, 'class_arm_id' => $arm->id, 'admission_date' => today()]);
    }

    private function pendingOffer(string $name, AcademicLevel $level, User $admin): void
    {
        $candidate = Candidate::create(['user_id' => $this->user($name)->id, 'applied_level_id' => $level->id, 'name' => $name, 'phone' => '08000000000', 'status' => 'Offer Extended']);
        AdmissionOffer::create(['candidate_id' => $candidate->id, 'offered_by' => $admin->id, 'offer_date' => today(), 'response_deadline' => today()->addWeek(), 'status' => 'Pending', 'deposit_required' => false, 'deposit_paid' => false]);
    }
}
