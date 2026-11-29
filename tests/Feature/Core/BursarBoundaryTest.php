<?php

namespace Tests\Feature\Core;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\AcademicSession;
use App\Modules\Academics\Models\AcademicTerm;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Admissions\Models\Student;
use App\Modules\Core\Models\School;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AppNavigation;
use App\Modules\Core\Services\DefaultRoleCatalog;
use App\Modules\Core\TenantContext;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\InAppNotifications;
use App\Modules\Results\Models\ResultCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BursarBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_bursar_is_forbidden_from_gateway_academic_and_school_settings_while_admin_can_open_them(): void
    {
        $f = $this->fixture();

        $routes = [
            'payments.gateway.show' => [],
            'results.index' => [],
            'results.cards.show' => [$f['card']],
            'academics.index' => [],
            'cbt.staff.index' => [],
            'attendance.index' => [],
            'staff.index' => [],
            'school-profile.edit' => [],
        ];

        foreach ($routes as $name => $parameters) {
            $this->actingAs($f['bursar'])->get(route($name, $parameters))->assertForbidden();
            $this->actingAs($f['admin'])->get(route($name, $parameters))->assertOk();
        }
    }

    public function test_bursar_navigation_phone_bar_and_dashboard_are_money_only(): void
    {
        $f = $this->fixture();
        $navigation = app(AppNavigation::class);
        $items = collect($navigation->items($f['bursar']));
        $mobile = collect($navigation->mobileItems($f['bursar'], $items->all()));

        $this->assertSame([
            'Dashboard', 'Payments', 'Record payment', 'Awaiting approval', 'Receipts',
            'Fee schedule', 'Generate invoices', 'Not invoiced', 'Parents',
        ], $items->pluck('label')->all());
        $this->assertSame(['Home', 'Payments', 'Receipts'], $mobile->pluck('mobile_label')->all());

        $forbiddenLabels = [
            'Payment gateway', 'Academics', 'Results', 'Report cards', 'CBT',
            'Attendance', 'Assignments', 'E-Notes', 'Admissions', 'Staff', 'School Profile',
        ];
        foreach ($forbiddenLabels as $label) {
            $this->assertFalse($items->contains('label', $label));
            $this->assertFalse($mobile->contains('label', $label));
        }

        $dashboard = $this->actingAs($f['bursar'])->get(route('dashboard'))->assertOk();
        $dashboard->assertSee('Outstanding (term invoices)')
            ->assertSee('Recent payments')
            ->assertDontSee('Payment gateway')
            ->assertDontSee('Results')
            ->assertDontSee('Attendance')
            ->assertDontSee('CBT');
    }

    public function test_bursar_inbox_and_bell_exclude_academic_notifications(): void
    {
        $f = $this->fixture();
        Notification::create([
            'user_id' => $f['bursar']->id,
            'channel' => 'In App',
            'title' => 'Results submitted',
            'body' => 'Academic notice',
            'url' => '/results',
        ]);
        $money = Notification::create([
            'user_id' => $f['bursar']->id,
            'channel' => 'In App',
            'title' => 'Payment rejected',
            'body' => 'Money notice',
            'url' => '/payments/approvals',
        ]);

        $service = app(InAppNotifications::class);
        $this->assertSame(1, $service->unreadCount($f['bursar']));
        $this->assertSame([$money->id], $service->latestUnread($f['bursar'])->pluck('id')->all());

        $this->actingAs($f['bursar'])->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Payment rejected')
            ->assertDontSee('Results submitted')
            ->assertDontSee('Academic notice');
    }

    private function fixture(): array
    {
        $school = School::create(['name' => 'Oakfield']);
        config()->set('tenancy.default_school_id', $school->id);
        app(TenantContext::class)->set($school->id);
        $roles = app(DefaultRoleCatalog::class)->provision();

        $admin = $this->user('Boundary Admin', $roles['School Admin']->id);
        $bursar = $this->user('Boundary Bursar', $roles['Bursar']->id);
        $studentUser = $this->user('Boundary Student', $roles['Student']->id);
        $section = Section::create(['name' => 'Secondary', 'head_title' => 'Principal']);
        $level = AcademicLevel::create(['section_id' => $section->id, 'name' => 'Junior Secondary']);
        $class = SchoolClass::create(['academic_level_id' => $level->id, 'name' => 'JS 1']);
        $arm = ClassArm::create(['class_id' => $class->id, 'name' => 'Gold']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'class_arm_id' => $arm->id,
            'status' => Student::STATUS_ACTIVE,
            'admission_date' => today(),
        ]);
        $session = AcademicSession::create([
            'name' => '2026/2027',
            'start_date' => today()->subMonth(),
            'end_date' => today()->addYear(),
        ]);
        $term = AcademicTerm::create([
            'session_id' => $session->id,
            'name' => 'First Term',
            'start_date' => today()->subMonth(),
            'end_date' => today()->addMonth(),
        ]);
        $card = ResultCard::create([
            'student_id' => $student->id,
            'term_id' => $term->id,
            'class_arm_id' => $arm->id,
            'compiled_at' => now(),
        ]);

        return compact('school', 'admin', 'bursar', 'card');
    }

    private function user(string $name, int $roleId): User
    {
        $user = User::create([
            'name' => $name,
            'email' => str($name)->slug().'-'.uniqid().'@example.test',
            'password' => 'a-long-test-password',
            'status' => 'active',
        ]);
        $user->roles()->attach($roleId);

        return $user;
    }
}
