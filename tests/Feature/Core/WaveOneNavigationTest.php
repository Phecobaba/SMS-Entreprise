<?php

namespace Tests\Feature\Core;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Admissions\Models\Candidate;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AppNavigation;
use App\Modules\Core\Services\DefaultRoleCatalog;
use App\Modules\Core\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaveOneNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_navigation_is_grouped_permission_filtered_and_bell_only(): void
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        $roles = app(DefaultRoleCatalog::class)->provision();

        $admin = $this->user('Admin', $roles['School Admin']->id);
        $head = $this->user('Head', $roles['Head']->id);
        $teacher = $this->user('Teacher', $roles['Teacher']->id);
        $bursar = $this->user('Bursar', $roles['Bursar']->id);

        $section = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
        $section->heads()->attach($head, ['school_id' => $school->id]);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => 'Junior Secondary']);
        $class = SchoolClass::create(['academic_level_id' => $level->id, 'name' => 'JS 1']);
        ClassArm::create(['class_id' => $class->id, 'name' => 'Gold', 'form_teacher_user_id' => $teacher->id]);

        $navigation = app(AppNavigation::class);
        $adminItems = collect($navigation->items($admin));
        $headItems = collect($navigation->items($head));
        $teacherItems = collect($navigation->items($teacher));
        $bursarItems = collect($navigation->items($bursar));

        $this->assertSame([
            'Dashboard', 'Academics', 'Bulk subjects', 'Assign subject teachers', 'Assign Class manager', 'Promotion',
            'Results', 'Result configuration', 'CBT', 'CBT results', 'Assignments', 'E-Notes',
            'Attendance', 'Alerts', 'Applications', 'Exam sessions', 'Candidates', 'Entrance exams',
            'Admission settings', 'Students', 'Parents', 'Staff HR', 'Create staff account',
            'Staff access', 'Payments', 'Record payment', 'Awaiting approval', 'Receipts',
            'Fee schedule', 'Generate invoices', 'Not invoiced', 'Payment gateway', 'School Profile',
            'Website settings', 'Sign-in rules', 'Activity log',
        ], $adminItems->pluck('label')->all());
        $this->assertSame([
            'Dashboard', 'Classes', 'Levels', 'Subjects', 'Bulk subjects', 'Assign subject teachers',
            'Assign Class manager', 'Promotion', 'Results', 'Result configuration', 'CBT', 'CBT results', 'Attendance',
            'Alerts', 'Applications', 'Exam sessions', 'Staff', 'Students', 'Parents',
        ], $headItems->pluck('label')->all());
        $this->assertSame(['Dashboard', 'Attendance', 'Results', 'CBT results', 'Assignments', 'E-Notes'], $teacherItems->pluck('label')->all());
        $this->assertSame(['Dashboard', 'Payments', 'Record payment', 'Awaiting approval', 'Receipts', 'Fee schedule', 'Generate invoices', 'Not invoiced', 'Parents'], $bursarItems->pluck('label')->all());

        foreach ([$adminItems, $headItems, $teacherItems, $bursarItems] as $items) {
            $this->assertFalse($items->contains('label', 'Notifications'));
        }
        $this->assertFalse($adminItems->contains('label', 'Registration numbers'));
        $this->assertFalse($bursarItems->contains('label', 'Payment gateway'));
        $this->assertSame(['Home', 'Results', 'Admissions', 'Fees'], collect($navigation->mobileItems($admin, $adminItems->all()))->pluck('mobile_label')->all());
        $this->assertSame(['Home', 'Results', 'Attendance', 'Students'], collect($navigation->mobileItems($head, $headItems->all()))->pluck('mobile_label')->all());
        $this->assertSame(['Home', 'Attendance', 'Scores'], collect($navigation->mobileItems($teacher, $teacherItems->all()))->pluck('mobile_label')->all());
        $this->assertSame(['Home', 'Payments', 'Receipts'], collect($navigation->mobileItems($bursar, $bursarItems->all()))->pluck('mobile_label')->all());
    }

    public function test_candidate_navigation_has_no_account_or_notifications_destination(): void
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        $section = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => 'Junior Secondary']);
        $candidateUser = User::create(['name' => 'Candidate', 'username' => 'candidate', 'password' => 'password']);
        Candidate::create(['user_id' => $candidateUser->id, 'applied_level_id' => $level->id, 'name' => 'Candidate', 'phone' => '08000000000', 'status' => 'Payment Confirmed']);

        $navigation = app(AppNavigation::class);
        $items = collect($navigation->items($candidateUser));

        $this->assertSame(['My Admission', 'My Exams'], $items->pluck('label')->all());
        $this->assertFalse($items->contains('label', 'Account'));
        $this->assertFalse($items->contains('label', 'Notifications'));
        $this->assertSame(['My Admission', 'My Exams'], collect($navigation->mobileItems($candidateUser, $items->all()))->pluck('mobile_label')->all());
    }

    public function test_signed_out_pages_have_no_tooltips_or_account_explanation_copy(): void
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);

        $login = $this->get(route('login'))->assertOk();
        $login->assertSee('Use the email or username and password the school gave you.');

        foreach ([route('login'), route('password.request'), route('password.request.confirmation')] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertDontSee('title="', false)
                ->assertDontSee('Students and parents:')
                ->assertDontSee('Forgot your username or have no email?')
                ->assertDontSee('Enter your email address or username.')
                ->assertDontSee('If an account matches, a reset link has been sent.');
        }
    }

    private function user(string $name, int $roleId): User
    {
        $user = User::create([
            'name' => $name,
            'email' => strtolower($name).'@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->roles()->attach($roleId);

        return $user;
    }
}
