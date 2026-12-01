<?php

namespace App\Modules\Core\Services;

use App\Modules\Admissions\Models\Student;
use App\Modules\Admissions\Services\AdmissionPipeline;
use App\Modules\Core\Models\User;
use App\Modules\Portals\Services\PortalContext;
use Illuminate\Support\Facades\Route;

class AppNavigation
{
    private array $itemsByUser = [];

    private array $staffFlagsByUser = [];

    public function __construct(private readonly SchoolFeatures $features) {}

    public function staffKind(User $user): ?string
    {
        if ($user->can('view_all_sections')) {
            return 'admin';
        }
        if ($user->can('approve_results') || $user->can('view_attendance_alerts') || $user->can('manage_promotions')
            || $user->can('manage_section_subjects') || $user->can('manage_section_teacher_assignments')
            || $user->can('manage_section_levels') || $user->can('manage_section_arms')
            || $user->can('manage_section_result_settings') || $user->can('manage_exam_sessions')) {
            return 'head';
        }
        if ($this->hasTeaching($user)) {
            return 'teacher';
        }
        if ($user->can('manage_payments')) {
            return 'bursar';
        }

        return null;
    }

    public function items(User $user): array
    {
        if (isset($this->itemsByUser[$user->id])) {
            return $this->itemsByUser[$user->id];
        }

        $kind = $this->staffKind($user);
        if (! $kind) {
            $portal = app(PortalContext::class);
            $portalContext = request()->user()?->id === $user->id ? $portal->for(request()) : null;
            if (($portalContext['kind'] ?? null) === 'student') {
                return $this->itemsByUser[$user->id] = $this->studentItems($portalContext);
            }
            if (($portalContext['kind'] ?? null) === 'parent') {
                return $this->itemsByUser[$user->id] = $this->parentItems($portal, $portalContext);
            }
        }

        $groups = $this->staffGroups($user);
        if ($groups !== []) {
            // The highest-scope workspace owns duplicate destinations. This keeps
            // an Admin's Results link in review, while a teaching-only account
            // continues to open its score-entry workspace.
            $roleItems = in_array('admin', $groups, true)
                ? $this->adminItems($user)
                : (in_array('head', $groups, true)
                    ? [...$this->headItems($user), ...$this->teacherItems($user)]
                    : $this->teacherItems($user));
            $items = $this->deduplicate($roleItems);
        } else {
            $items = match ($kind) {
                'bursar' => $this->bursarItems($user),
                default => $this->generalItems($user),
            };
        }

        return $this->itemsByUser[$user->id] = $items;
    }

    public function staffGroups(User $user): array
    {
        $groups = [];
        if ($this->hasTeaching($user)) {
            $groups[] = 'teaching';
        }
        if ($this->hasHeadScope($user)) {
            $groups[] = 'head';
        }
        if ($user->can('view_all_sections')) {
            $groups[] = 'admin';
        }

        return $groups;
    }

    public function mobileItems(User $user, ?array $items = null): array
    {
        $items ??= $this->items($user);
        $labels = collect($items)->pluck('label')->all();
        $kind = $this->staffKind($user);
        $wanted = match ($kind) {
            'admin' => ['Dashboard' => 'Home', 'Results' => 'Results', 'Applications' => 'Admissions', 'Payments' => 'Fees'],
            'head' => ['Dashboard' => 'Home', 'Results' => 'Results', 'Attendance' => 'Attendance', 'Students' => 'Students'],
            'teacher' => ['Dashboard' => 'Home', 'Attendance' => 'Attendance', 'Results' => 'Scores', 'Classes' => 'Classes'],
            'bursar' => ['Dashboard' => 'Home', 'Payments' => 'Payments', 'Invoices' => 'Invoices', 'Receipts' => 'Receipts'],
            default => in_array('My Admission', $labels, true)
                ? ['My Admission' => 'My Admission', 'My Exams' => 'My Exams']
                : (in_array('Exams', $labels, true)
                    ? ['Dashboard' => 'Home', 'Assignments' => 'Assignments', 'Exams' => 'Exams', 'Results' => 'Results']
                    : ['Dashboard' => 'Home', 'Results' => 'Results', 'Fees' => 'Fees', 'Attendance' => 'Attendance']),
        };

        return collect($wanted)->map(function (string $mobileLabel, string $label) use ($items): ?array {
            $item = collect($items)->firstWhere('label', $label)
                ?? collect($items)->flatMap(fn (array $candidate): array => $candidate['children'] ?? [])->firstWhere('label', $label);
            if (! $item) {
                return null;
            }
            $item['mobile_label'] = $mobileLabel;

            return $item;
        })->filter()->values()->all();
    }

    private function adminItems(User $user): array
    {
        return $this->withResultsWorkspace($this->allowed($user, [
            ['Dashboard', 'dashboard', 'view_dashboard', null],
            ['Academics', 'academics.index', 'manage_academics', 'Academics'],
            ['Bulk subjects', 'academics.bulk-subjects.index', 'manage_academics', 'Academics'],
            ['Assign subject teachers', 'academics.teacher-assignments.index', 'manage_result_settings', 'Academics'],
            ['Assign Class manager', 'academics.class-managers.index', 'manage_attendance', 'Academics'],
            ['Promotion', 'academics.promotion.index', 'manage_promotions', 'Academics'],
            ['Results', 'results.index', 'view_results_workspace', 'Results and exams'],
            ['Result configuration', 'results.configuration', 'manage_result_settings', 'Results and exams'],
            ['CBT', 'cbt.staff.index', 'manage_cbt', 'Results and exams'],
            ['CBT results', 'cbt.results.index', 'view_cbt_results', 'Results and exams'],
            ['Assignments', 'assignments.index', 'mark_assignments', 'Classwork'],
            ['E-Notes', 'enotes.index', 'upload_enotes', 'Classwork'],
            ['Attendance', 'attendance.index', 'mark_attendance', 'Attendance'],
            ['Alerts', 'attendance.alerts', 'view_attendance_alerts', 'Attendance'],
            ['Applications', 'admissions.applications.index', 'manage_admissions', 'Admissions'],
            ['Exam sessions', 'admissions.sessions.index', 'manage_exam_sessions', 'Admissions'],
            ['Candidates', 'admissions.index', 'manage_admissions', 'Admissions'],
            ['Entrance exams', 'cbt.staff.entrance', 'manage_cbt', 'Admissions'],
            ['Admission settings', 'admissions.applications.settings', 'manage_admissions', 'Admissions'],
            ['Students', 'students.index', 'view_students', 'People'],
            ['Parents', 'parents.index', 'view_parents', 'People'],
            ['Staff HR', 'staff.index', 'manage_staff_records', 'People'],
            ['Create staff account', 'staff.accounts.create', 'create_staff', 'People'],
            ['Staff access', 'staff.access.index', 'manage_staff_access', 'People'],
            ['Payments', 'payments.index', 'manage_payments', 'Fees'],
            ['Record payment', 'payments.record.index', 'manage_payments', 'Fees'],
            ['Awaiting approval', 'payments.approvals.index', 'manage_payments', 'Fees'],
            ['Receipts', 'payments.receipts.index', 'manage_payments', 'Fees'],
            ['Fee schedule', 'fees.schedule.index', 'manage_fee_schedule', 'Fees'],
            ['Generate invoices', 'fees.generate.index', 'manage_fee_schedule', 'Fees'],
            ['Not invoiced', 'fees.not-invoiced.index', 'manage_fee_schedule', 'Fees'],
            ['Payment gateway', 'payments.gateway.show', 'manage_payment_gateway', 'Fees'],
            ['School Profile', 'school-profile.edit', 'manage_school_profile', 'School setup'],
            ['Website settings', 'website-settings.edit', 'manage_school_profile', 'School setup'],
            ['Registration numbers', 'registration-numbers.edit', 'manage_registration_numbers', 'School setup'],
            ['Sign-in rules', 'sign-in-rules.show', 'view_sign_in_rules', 'School setup'],
            ['Activity log', 'activity-log.index', 'view_activity_log', 'School setup'],
        ]), 'review');
    }

    private function headItems(User $user): array
    {
        return $this->withResultsWorkspace($this->allowed($user, [
            ['Dashboard', 'dashboard', 'view_dashboard', null],
            ['Classes', 'academics.classes.index', 'manage_section_classes', 'Academics'],
            ['Levels', 'academics.levels.index', 'manage_section_levels', 'Academics'],
            ['Subjects', 'academics.setup', 'manage_section_subjects', 'Academics'],
            ['Bulk subjects', 'academics.bulk-subjects.index', 'manage_section_subjects', 'Academics'],
            ['Assign subject teachers', 'academics.teacher-assignments.index', 'manage_section_teacher_assignments', 'Academics'],
            ['Assign Class manager', 'academics.class-managers.index', 'manage_attendance', 'Academics'],
            ['Promotion', 'academics.promotion.index', 'manage_promotions', 'Academics'],
            ['Results', 'results.index', 'view_results_workspace', 'Results and exams'],
            ['Result configuration', 'results.configuration', 'manage_section_result_settings', 'Results and exams'],
            ['CBT', 'cbt.staff.index', 'manage_cbt', 'Results and exams'],
            ['CBT results', 'cbt.results.index', 'view_cbt_results', 'Results and exams'],
            ['Attendance', 'attendance.index', 'manage_attendance', 'Attendance'],
            ['Alerts', 'attendance.alerts', 'view_attendance_alerts', 'Attendance'],
            ['Applications', 'admissions.applications.index', 'manage_exam_sessions', 'Admissions'],
            ['Exam sessions', 'admissions.sessions.index', 'manage_exam_sessions', 'Admissions'],
            ['Staff', 'head.staff.index', 'view_section_staff', 'People'],
            ['Students', 'students.index', 'view_students', 'People'],
            ['Parents', 'parents.index', 'view_parents', 'People'],
        ]), 'review');
    }

    private function bursarItems(User $user): array
    {
        return $this->allowed($user, [
            ['Dashboard', 'dashboard', 'view_dashboard', null],
            ['Payments', 'payments.index', 'manage_payments', 'Fees'],
            ['Record payment', 'payments.record.index', 'manage_payments', 'Fees'],
            ['Awaiting approval', 'payments.approvals.index', 'manage_payments', 'Fees'],
            ['Receipts', 'payments.receipts.index', 'manage_payments', 'Fees'],
            ['Fee schedule', 'fees.schedule.index', 'manage_fee_schedule', 'Fees'],
            ['Generate invoices', 'fees.generate.index', 'manage_fee_schedule', 'Fees'],
            ['Not invoiced', 'fees.not-invoiced.index', 'manage_fee_schedule', 'Fees'],
            ['Parents', 'parents.index', 'view_parents', 'People'],
        ]);
    }

    private function teacherItems(User $user): array
    {
        $definitions = [
            ['Dashboard', 'dashboard', 'view_dashboard', null],
            ['Results', 'results.index', 'view_results_workspace', 'Results and exams'],
            ['CBT results', 'cbt.results.index', 'view_cbt_results', 'Results and exams'],
            ['Assignments', 'assignments.index', 'mark_assignments', 'Classwork'],
            ['E-Notes', 'enotes.index', 'upload_enotes', 'Classwork'],
        ];
        if ($user->can('manage_attendance') || $this->staffFlags($user)['form_teacher']) {
            array_splice($definitions, 1, 0, [[
                'Attendance', 'attendance.index', 'mark_attendance', 'Attendance',
            ]]);
        }

        return $this->withResultsWorkspace($this->allowed($user, $definitions), 'teaching');
    }

    private function hasTeaching(User $user): bool
    {
        if (! $user->can('view_dashboard')) {
            return false;
        }

        $flags = $this->staffFlags($user);

        return $flags['teaching'];
    }

    private function hasHeadScope(User $user): bool
    {
        return $this->staffFlags($user)['head'];
    }

    private function staffFlags(User $user): array
    {
        if (isset($this->staffFlagsByUser[$user->id])) {
            return $this->staffFlagsByUser[$user->id];
        }

        $flags = User::query()->whereKey($user->id)
            ->withExists(['teacherSubjectAssignments', 'formTeacherArms', 'headSections'])
            ->firstOrFail();

        return $this->staffFlagsByUser[$user->id] = [
            'teaching' => (bool) ($flags->teacher_subject_assignments_exists || $flags->form_teacher_arms_exists),
            'form_teacher' => (bool) $flags->form_teacher_arms_exists,
            'head' => (bool) $flags->head_sections_exists,
        ];
    }

    private function generalItems(User $user): array
    {
        $items = $this->allowed($user, [
            ['Dashboard', 'dashboard', 'view_dashboard', null],
        ]);
        if (app(AdmissionPipeline::class)->candidateForUser($user)) {
            $items[] = $this->item('My Admission', 'admissions.mine');
            $items[] = $this->item('My Exams', 'cbt.mine');
        }

        return $items;
    }

    private function studentItems(array $context): array
    {
        if (($context['selected']['restricted'] ?? false) === true) {
            $items = [
                $this->item('Dashboard', 'dashboard'),
                $this->item('Results', 'results.mine.index'),
            ];
            if (($context['selected']['status'] ?? null) === Student::STATUS_GRADUATED) {
                $items[] = $this->item('Attendance', 'attendance.mine');
            }
            $items[] = $this->item('Receipts', 'payments.mine.index');

            return $items;
        }

        return [
            $this->item('Dashboard', 'dashboard'),
            $this->item('Exams', 'cbt.mine'),
            $this->item('Results', 'results.mine.index'),
            $this->item('Assignments', 'assignments.mine'),
            $this->item('Attendance', 'attendance.mine'),
            $this->item('Fees', 'payments.mine.index'),
            $this->item('E-Notes', 'enotes.mine'),
        ];
    }

    private function parentItems(PortalContext $portal, array $context): array
    {
        if (($context['selected']['restricted'] ?? false) === true) {
            $routes = [['Dashboard', 'dashboard'], ['Results', 'results.mine.index']];
            if (($context['selected']['status'] ?? null) === Student::STATUS_GRADUATED) {
                $routes[] = ['Attendance', 'attendance.mine'];
            }
            $routes[] = ['Receipts', 'payments.mine.index'];
        } else {
            $routes = [['Dashboard', 'dashboard'], ['Results', 'results.mine.index'], ['Attendance', 'attendance.mine'], ['Fees', 'payments.mine.index'], ['Assignments', 'assignments.parent']];
        }

        $items = collect($routes)->map(fn (array $definition): array => [
            'label' => $definition[0],
            'url' => $portal->url($definition[1], context: $context),
            'group' => null,
        ])->all();

        return $items;
    }

    private function allowed(User $user, array $definitions): array
    {
        $items = [];
        foreach ($definitions as $definition) {
            [$label, $route, $permission, $group] = $definition;
            if ($label === 'Registration numbers' && ! $this->features->usesRegistrationNumbers()) {
                continue;
            }
            if (Route::has($route) && $user->can($permission)) {
                $children = collect($definition[4] ?? [])->filter(
                    fn (array $child): bool => Route::has($child[1]) && $user->can($child[2]),
                )->map(fn (array $child): array => $this->item($child[0], $child[1]))->values()->all();
                $items[] = $this->item($label, $route, $group, $children);
            }
        }

        return $items;
    }

    private function item(string $label, string $route, ?string $group = null, array $children = []): array
    {
        return ['label' => $label, 'url' => route($route), 'group' => $group, 'children' => $children];
    }

    private function deduplicate(array $items): array
    {
        $seen = [];

        return collect($items)->filter(function (array $item) use (&$seen): bool {
            $key = parse_url($item['url'], PHP_URL_PATH) ?: $item['url'];
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            return true;
        })->values()->all();
    }

    private function withResultsWorkspace(array $items, string $workspace): array
    {
        return collect($items)->map(function (array $item) use ($workspace): array {
            if ($item['label'] === 'Results') {
                $item['url'] = route('results.index', ['workspace' => $workspace]);
            }

            return $item;
        })->all();
    }
}
