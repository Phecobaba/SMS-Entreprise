<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Services\ClassPlacement;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Admissions\Models\Student;
use App\Modules\Admissions\Services\PromotionService;
use App\Modules\Admissions\Services\RegistrationNumbers;
use App\Modules\Admissions\Services\StudentAccounts;
use App\Modules\Admissions\Services\StudentDirectory;
use App\Modules\Assignments\Models\ParentProfile;
use App\Modules\Assignments\Services\AssignmentService;
use App\Modules\Assignments\Services\ParentDirectory;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Core\Services\SchoolFeatures;
use App\Modules\Core\TenantContext;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Results\Services\ResultCards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request, SchoolFeatures $features, SectionAccess $access): View
    {
        Gate::authorize('view_students');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'section' => ['nullable', 'integer'],
            'class' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([Student::STATUS_ACTIVE, Student::STATUS_AWAITING, Student::STATUS_GRADUATED])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $sectionId = isset($filters['section']) ? (int) $filters['section'] : null;
        $query = Student::with(['user', 'classArm.schoolClass.level.section']);
        $access->scopeStudents($query, $request->user(), $sectionId);
        $query
            ->when($search !== '', function ($query) use ($search, $features): void {
                $query->where(function ($part) use ($search, $features): void {
                    $part->whereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('user', fn ($user) => $user->where('username', 'like', '%'.$search.'%'));
                    if ($features->usesRegistrationNumbers()) {
                        $part->orWhere('registration_number', 'like', '%'.strtoupper($search).'%')
                            ->orWhereHas('registrationHistory', fn ($history) => $history->where('new_number', 'like', '%'.strtoupper($search).'%'));
                    }
                });
            })
            ->when($filters['class'] ?? null, fn ($builder, $id) => $builder->whereHas(
                'classArm', fn ($arm) => $arm->where('class_id', $id),
            ));
        $statusCounts = collect([Student::STATUS_ACTIVE, Student::STATUS_AWAITING, Student::STATUS_GRADUATED])
            ->mapWithKeys(fn (string $status): array => [$status => (clone $query)->where('status', $status)->count()]);
        $students = $query->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('status', $status))
            ->orderBy('id')->paginate(20)->withQueryString();

        $sections = Section::query()->whereIn('id', $access->sectionIds($request->user()))
            ->orderBy('name')->limit(100)->get();
        $classesQuery = SchoolClass::with('level.section');
        $access->scopeClasses($classesQuery, $request->user(), $sectionId);
        $classes = $classesQuery->orderBy('name')->limit(200)->get();
        $selectedClassId = isset($filters['class']) ? (int) $filters['class'] : null;
        $targetArms = collect();
        if ($selectedClassId && $classes->contains('id', $selectedClassId)) {
            $targetArms = ClassArm::visible()->where('class_id', $selectedClassId)->orderBy('name')->get();
        }

        return view('students.index', [
            'students' => $students,
            'sections' => $sections,
            'classes' => $classes,
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'usesRegistrationNumbers' => $features->usesRegistrationNumbers(),
            'targetArms' => $targetArms,
        ]);
    }

    public function previewArmMove(Request $request, SectionAccess $access): RedirectResponse
    {
        Gate::authorize('view_students');
        $data = $request->validate([
            'students' => ['required', 'array', 'min:1', 'max:200'],
            'students.*' => ['integer'], 'target_arm_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
        ]);
        $access->assertClass($request->user(), (int) $data['class_id']);
        $target = ClassArm::visible()->where('class_id', (int) $data['class_id'])->findOrFail((int) $data['target_arm_id']);
        $visible = Student::active()->whereIn('id', $data['students']);
        $access->scopeStudents($visible, $request->user());
        abort_unless($visible->whereHas('classArm', fn ($arm) => $arm->where('class_id', $data['class_id']))->count() === count(array_unique($data['students'])), 404);
        $token = Str::random(48);
        session()->put('student_arm_move.'.$token, [
            'owner_id' => $request->user()->id, 'student_ids' => array_values(array_unique(array_map('intval', $data['students']))),
            'target_arm_id' => $target->id, 'class_id' => (int) $data['class_id'],
        ]);

        return redirect()->route('students.index', ['class' => $data['class_id']])->with('arm_move_preview', [
            'token' => $token, 'count' => count(array_unique($data['students'])),
            'label' => $target->schoolClass?->name.' '.$target->name,
        ]);
    }

    public function applyArmMove(Request $request, PromotionService $promotions): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:48']]);
        $stage = session()->pull('student_arm_move.'.$data['token']);
        abort_unless(is_array($stage) && (int) ($stage['owner_id'] ?? 0) === $request->user()->id, 403);
        $report = $promotions->moveToArm($request->user(), $stage['student_ids'], (int) $stage['target_arm_id']);
        $message = $report['moved'].' pupil'.($report['moved'] === 1 ? '' : 's').' moved.';
        if ($report['assign_managers']) {
            $message .= ' Assign a class manager to each arm.';
        }

        return redirect()->route('students.index', ['class' => $stage['class_id']])->with('status', $message);
    }

    public function create(Request $request, RegistrationNumbers $numbers, ParentDirectory $parents, SchoolFeatures $features): View
    {
        Gate::authorize('create_students');
        $arms = ClassArm::visible()->with('schoolClass.level.section')->whereHas('schoolClass.level.section')
            ->orderBy('id')->limit(500)->get();
        $selectedArm = $request->integer('class_arm_id');
        $parentSearch = trim((string) $request->query('parent_search', ''));
        $parentChoices = $parents->parentChoices($parentSearch);
        $selectedParent = $request->integer('parent_id')
            ? $parents->activeParent($request->integer('parent_id'))
            : null;

        $selectedArmModel = $selectedArm ? $arms->firstWhere('id', $selectedArm) : null;

        return view('students.create', compact('arms', 'selectedArm', 'selectedArmModel', 'parentSearch', 'parentChoices', 'selectedParent') + [
            'sections' => Section::orderBy('name')->limit(100)->get(),
            'classes' => SchoolClass::with('level.section')->orderBy('name')->limit(200)->get(),
            'preview' => $selectedArm && $arms->contains('id', $selectedArm) ? $numbers->preview($selectedArm) : null,
            'usesRegistrationNumbers' => $features->usesRegistrationNumbers(),
        ]);
    }

    public function store(Request $request, StudentAccounts $accounts, SchoolFeatures $features, ClassPlacement $placements): Response
    {
        Gate::authorize('create_students');
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'surname' => ['required', 'string', 'max:100'],
            'other_names' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'section_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'class_arm_id' => ['nullable', 'integer'],
            'registration_mode' => [$features->usesRegistrationNumbers() ? 'required' : 'nullable', Rule::in(['automatic', 'typed'])],
            'registration_number' => ['nullable', $features->usesRegistrationNumbers() ? 'required_if:registration_mode,typed' : 'nullable', 'string', 'max:64'],
            'username' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->where('school_id', app(TenantContext::class)->id())],
            'parent_mode' => ['required', Rule::in(['none', 'new', 'existing'])],
            'parent_name' => ['nullable', 'required_if:parent_mode,new', 'string', 'max:255'],
            'parent_username' => ['nullable', 'required_if:parent_mode,new', 'string', 'max:30'],
            'parent_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->where('school_id', app(TenantContext::class)->id())],
            'parent_id' => ['nullable', 'required_if:parent_mode,existing', 'integer'],
        ]);
        $section = Section::findOrFail((int) $data['section_id']);
        $class = SchoolClass::with('level')->findOrFail((int) $data['class_id']);
        abort_unless((int) $class->level?->section_id === (int) $section->id, 422);
        $arm = $placements->resolve($class, $data['class_arm_id'] ?? null);
        $data['class_arm_id'] = $arm->id;
        $data['name'] = collect([$data['first_name'], $data['other_names'] ?? null, $data['surname']])
            ->filter(fn ($part) => filled($part))->map(fn ($part) => trim((string) $part))->join(' ');
        if (! $features->usesRegistrationNumbers()) {
            $data['registration_mode'] = 'automatic';
            unset($data['registration_number']);
        }
        $created = $accounts->create($data, $request->user());
        $created['student']->loadMissing('classArm.schoolClass');

        return response()->view('students.credentials', $created)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }

    public function show(
        Student $student,
        Request $request,
        RegistrationNumbers $numbers,
        ParentDirectory $parents,
        SchoolFeatures $features,
        SectionAccess $access,
        AttendanceService $attendance,
        ResultCards $results,
        PaymentLedger $payments,
    ): View {
        Gate::authorize('view_students');
        $visible = Student::whereKey($student->id);
        $access->scopeStudents($visible, $request->user());
        abort_unless($visible->exists(), 404);
        $student->load(['user', 'classArm.schoolClass.level.section', 'registrationHistory.changedBy', 'parents.user', 'parents.students.user']);
        $parentSearch = trim((string) $request->query('parent_search', ''));
        $parentChoices = $request->user()->can('manage_parent_accounts')
            ? $parents->parentChoices($parentSearch)->reject(fn (ParentProfile $parent) => $student->parents->contains('id', $parent->id))
            : collect();

        return view('students.show', compact('student', 'parentSearch', 'parentChoices') + [
            'recentAttendance' => $attendance->recentForStudent($student->id),
            'resultCards' => $results->recentForStudent($student->id),
            'invoices' => $payments->recentInvoicesForStudent($student->id),
            'usesRegistrationNumbers' => $features->usesRegistrationNumbers(),
            'classes' => tap(SchoolClass::with(['level.section', 'arms'])->orderBy('name'), fn ($query) => $access->scopeClasses($query, $request->user()))->limit(200)->get(),
        ]);
    }

    public function linkParent(Student $student, Request $request, ParentDirectory $parents): RedirectResponse
    {
        $data = $request->validate(['parent_id' => ['required', 'integer']]);
        $parents->link($parents->activeParent((int) $data['parent_id']), $student, $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Parent linked.');
    }

    public function createParent(Student $student, Request $request, AssignmentService $service): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')
                ->where('school_id', app(TenantContext::class)->id())],
        ]);
        $created = $service->createParentWithWard($data + ['student_id' => $student->id], $request->user());
        $parent = ParentProfile::with(['user', 'students.user'])->where('user_id', $created['user']->id)->firstOrFail();

        return response()->view('students.reset-credentials', $created + [
            'heading' => $created['user']->name,
            'student' => app(StudentDirectory::class)->findForPortal($student->id),
            'parent' => $parent,
            'doneUrl' => route('students.show', $student),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')->header('Pragma', 'no-cache');
    }

    public function unlinkParent(Student $student, ParentProfile $parent, Request $request, ParentDirectory $parents): RedirectResponse
    {
        $parents->unlink($parent, $student, $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Parent unlinked.');
    }

    public function update(Student $student, Request $request, StudentAccounts $accounts, ClassPlacement $placements): RedirectResponse
    {
        Gate::authorize('manage_student_accounts');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'class_id' => ['nullable', 'integer'],
            'class_arm_id' => ['nullable', 'integer'],
        ]);
        if (isset($data['class_id'])) {
            $class = SchoolClass::findOrFail((int) $data['class_id']);
            $arm = $placements->resolve($class, $data['class_arm_id'] ?? null);
            app(SectionAccess::class)->assertClassArm($request->user(), $arm->id);
            $data['class_arm_id'] = $arm->id;
        }
        $accounts->update($student, $data, $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Student details saved.');
    }

    public function changeNumber(Student $student, Request $request, RegistrationNumbers $numbers): RedirectResponse
    {
        $data = $request->validate(['registration_number' => ['required', 'string', 'max:64']]);
        $numbers->change($student, $data['registration_number'], $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Registration number changed.');
    }

    public function resetStudent(Student $student, Request $request, StudentAccounts $accounts): Response
    {
        $reset = $accounts->resetStudent($student->load('user', 'classArm.schoolClass'), $request->user());

        return response()->view('students.reset-credentials', $reset + ['heading' => $student->user->name, 'student' => $student])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')->header('Pragma', 'no-cache');
    }

    public function resetParent(Student $student, ParentProfile $parent, Request $request, StudentAccounts $accounts): Response
    {
        abort_unless($parent->students()->whereKey($student->id)->exists(), 404);
        $reset = $accounts->resetParent($parent->load('user', 'students.user'), $request->user());

        return response()->view('students.reset-credentials', $reset + ['heading' => $parent->user->name, 'student' => $student, 'parent' => $parent])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')->header('Pragma', 'no-cache');
    }
}
