<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\AcademicSession;
use App\Modules\Academics\Models\AcademicTerm;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\Department;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Models\TeacherSubjectAssignment;
use App\Modules\Academics\Services\AcademicDeleteGuard;
use App\Modules\Academics\Services\ClassOrderingService;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Academics\Services\SubjectManagement;
use App\Modules\Academics\Services\SubjectReferences;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Core\TenantContext;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AcademicConfigurationController extends Controller
{
    public function levels(Request $request, SectionAccess $sections): View
    {
        $actor = $request->user();
        abort_unless($actor->can('manage_academics') || $actor->can('manage_section_levels'), 403);
        $assignedIds = $sections->sectionIds($actor);
        $canViewAll = $actor->can('view_all_sections');
        $query = $sections->scopeLevels(AcademicLevel::with('section')->withCount('classes'), $actor);

        return view('academics.levels', [
            'levels' => $query->orderBy('name')->limit(100)->get(),
            'sections' => Section::when(! $canViewAll, fn ($q) => $q->whereIn('id', $assignedIds))->orderBy('name')->get(),
            'canViewAll' => $canViewAll,
            'hasSection' => $canViewAll || $assignedIds !== [],
        ]);
    }

    public function sessions(): View
    {
        return view('academics.sessions', [
            'sessions' => AcademicSession::with(['terms' => fn ($query) => $query->orderBy('start_date')])
                ->withCount('terms')->orderByDesc('start_date')->limit(100)->get(),
            'terms' => AcademicTerm::with('session')->orderByDesc('start_date')->limit(100)->get(),
            'sessionOptions' => AcademicSession::orderByDesc('start_date')->limit(100)->get(),
        ]);
    }

    public function index(Request $request, SectionAccess $sectionAccess): View
    {
        $this->authorizeSubjects($request);
        $actor = $request->user();
        $canViewAll = $actor->can('manage_academics');
        $sectionIds = $sectionAccess->sectionIds($actor);
        $sections = Section::when(! $canViewAll, fn ($query) => $query->whereIn('id', $sectionIds))
            ->orderBy('name')->limit(100)->get();
        $sectionId = $canViewAll
            ? ($request->filled('section') ? $request->integer('section') : null)
            : $sections->first()?->id;
        if ($sectionId) {
            $sectionAccess->assertSection($actor, $sectionId);
        }
        $classIds = $sectionId
            ? SchoolClass::whereHas('level', fn ($query) => $query->where('section_id', $sectionId))->pluck('id')
            : SchoolClass::pluck('id');
        $subjectQuery = Subject::with('section')->withCount(['classSubjects', 'results'])
            ->when($sectionId, fn ($query) => $query->where('section_id', $sectionId));

        $subjects = $subjectQuery->orderByRaw("CASE WHEN group_label IS NULL OR group_label = '' THEN 1 ELSE 0 END")
            ->orderBy('group_label')->orderBy('display_order')->orderBy('name')->paginate(15, ['*'], 'subjects_page')->withQueryString();
        $assignments = ClassSubject::with(['schoolClass.level.section', 'subject.section'])
            ->whereIn('class_id', $classIds)->latest()->paginate(15, ['*'], 'assignments_page')->withQueryString();
        $pairClassIds = $assignments->pluck('class_id');
        $pairSubjectIds = $assignments->pluck('subject_id');
        $assignmentTeacherCounts = TeacherSubjectAssignment::whereIn('class_id', $pairClassIds)
            ->whereIn('subject_id', $pairSubjectIds)->selectRaw('class_id, subject_id, count(*) as aggregate')
            ->groupBy('class_id', 'subject_id')->get()->mapWithKeys(
                fn ($row): array => [$row->class_id.':'.$row->subject_id => (int) $row->aggregate],
            );
        $assignmentResultCounts = Result::query()->join('class_arms', function ($join): void {
            $join->on('class_arms.id', '=', 'results.class_arm_id')->on('class_arms.school_id', '=', 'results.school_id');
        })->whereIn('class_arms.class_id', $pairClassIds)->whereIn('results.subject_id', $pairSubjectIds)
            ->selectRaw('class_arms.class_id, results.subject_id, count(results.id) as aggregate')
            ->groupBy('class_arms.class_id', 'results.subject_id')->get()->mapWithKeys(
                fn ($row): array => [$row->class_id.':'.$row->subject_id => (int) $row->aggregate],
            );
        $editingSubject = null;
        if ($request->filled('edit')) {
            $editingSubject = Subject::with('section')->whereKey($request->integer('edit'))
                ->when($sectionId, fn ($query) => $query->where('section_id', $sectionId))->firstOrFail();
            $sectionAccess->assertSubject($actor, $editingSubject->id);
        }

        return view('academics.configuration', [
            'subjects' => $subjects,
            'assignments' => $assignments,
            'assignmentTeacherCounts' => $assignmentTeacherCounts,
            'assignmentResultCounts' => $assignmentResultCounts,
            'classOptions' => SchoolClass::with('level')->whereIn('id', $classIds)->orderBy('name')->limit(100)->get(),
            'subjectOptions' => Subject::when($sectionId, fn ($query) => $query->where('section_id', $sectionId))->orderBy('name')->limit(100)->get(),
            'sections' => $sections,
            'sectionId' => $sectionId,
            'canViewAll' => $canViewAll,
            'hasSection' => $canViewAll || $sectionId !== null,
            'activeSetup' => $request->query('view') === 'class-subjects' ? 'class-subjects' : 'subjects',
            'setupAction' => in_array($request->query('action'), ['add-subject', 'add-class-subject'], true) ? $request->query('action') : null,
            'editingSubject' => $editingSubject,
            'groupSuggestions' => Subject::when($sectionId, fn ($query) => $query->where('section_id', $sectionId))
                ->whereNotNull('group_label')->where('group_label', '!=', '')->distinct()->orderBy('group_label')->pluck('group_label'),
            'subjectBulkPreview' => session('subject_bulk_preview'),
            'classSubjectCopyPreview' => session('class_subject_copy_preview'),
        ]);
    }

    public function storeLevel(Request $request, TenantContext $context, SectionAccess $sections): RedirectResponse
    {
        $this->authorizeLevels($request);
        if ($request->user()->can('manage_academics')) {
            $sectionData = $request->validate([
                'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $context->id())],
            ]);
            $sectionId = (int) $sectionData['section_id'];
        } else {
            $sectionId = (int) ($sections->sectionIds($request->user())[0] ?? 0);
            if ($request->has('section_id') && (int) $request->input('section_id') !== $sectionId) {
                throw new AuthorizationException('A head cannot create a level in another section.');
            }
        }
        $sections->assertSection($request->user(), $sectionId);
        $sectionName = Section::findOrFail($sectionId)->name;
        $submittedName = trim((string) $request->input('name'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_levels')->where('school_id', $context->id())],
        ], ['name.unique' => "A level called {$submittedName} already exists in {$sectionName}. Choose a different name."]);

        AcademicLevel::create(['section_id' => $sectionId, 'name' => trim($data['name'])]);

        return redirect()->route('academics.levels.index')->with('status', 'Academic level added.');
    }

    public function storeSession(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_sessions')->where('school_id', $context->id())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        AcademicSession::create($data);

        return redirect()->route('academics.sessions.index')->with('status', 'Academic session added.');
    }

    public function storeTerm(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', $context->id())],
            'name' => ['required', 'string', 'max:100', Rule::unique('terms')->where('school_id', $context->id())->where('session_id', $request->input('session_id'))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        AcademicSession::findOrFail($data['session_id']);

        AcademicTerm::create($data);

        return redirect()->route('academics.sessions.index')->with('status', 'Term added.');
    }

    public function storeClass(Request $request, TenantContext $context, ClassOrderingService $ordering): RedirectResponse
    {
        abort_unless($ordering->mayManage($request->user()), 403);
        $rules = [
            'academic_level_id' => ['required', 'integer', Rule::exists('academic_levels', 'id')->where('school_id', $context->id())],
            'name' => ['required', 'string', 'max:100', Rule::unique('classes')->where('school_id', $context->id())->where('academic_level_id', $request->input('academic_level_id'))],
        ];
        if (Department::exists()) {
            $rules['department_id'] = ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $context->id())];
            $rules['placement'] = ['nullable', Rule::in(['new', 'same'])];
        }
        $rules['comes_after_id'] = ['nullable', 'integer', Rule::exists('classes', 'id')->where('school_id', $context->id())];
        $data = $request->validate($rules);
        if (! Department::exists()) {
            $data['department_id'] = null;
            $data['placement'] = 'new';
        }
        $data['placement'] ??= 'new';

        $ordering->create($data, $request->user());

        return redirect()->route('academics.classes.index')->with('status', 'Class added.');
    }

    public function updateClass(Request $request, SchoolClass $class, TenantContext $context, ClassOrderingService $ordering): RedirectResponse
    {
        abort_unless($ordering->mayManage($request->user()), 403);
        $ordering->assertMayManageClass($request->user(), $class);
        $rules = [
            'academic_level_id' => ['required', 'integer', Rule::exists('academic_levels', 'id')->where('school_id', $context->id())],
            'name' => ['required', 'string', 'max:100', Rule::unique('classes')->where('school_id', $context->id())->where('academic_level_id', $request->input('academic_level_id'))->ignore($class->id)],
        ];
        if (Department::exists()) {
            $rules['department_id'] = ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $context->id())];
            $rules['placement'] = ['nullable', Rule::in(['new', 'same'])];
        }
        $rules['comes_after_id'] = ['nullable', 'integer', Rule::exists('classes', 'id')->where('school_id', $context->id())];
        $data = $request->validate($rules);
        $data['department_id'] = Department::exists() ? ($data['department_id'] ?? null) : null;
        $data['placement'] = Department::exists() ? ($data['placement'] ?? 'new') : 'new';
        $ordering->update($class, $data, $request->user());

        return redirect()->route('academics.classes.index')->with('status', 'Class updated.');
    }

    public function storeArm(Request $request, TenantContext $context, SectionAccess $sections): RedirectResponse
    {
        abort_unless($request->user()->can('manage_academics') || $request->user()->can('manage_section_arms'), 403);
        $data = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('school_id', $context->id())],
            'name' => ['required', 'string', 'max:100', Rule::unique('class_arms')->where('school_id', $context->id())->where('class_id', $request->input('class_id'))],
        ]);

        $class = SchoolClass::findOrFail($data['class_id']);
        $sections->assertClass($request->user(), $class->id);
        ClassArm::create($data);

        return redirect()->route('academics.classes.index')->with('status', 'Class arm added.');
    }

    public function updateLevel(Request $request, AcademicLevel $level, TenantContext $context, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeLevels($request);
        $sections->assertLevel($request->user(), $level->id);
        if ($request->has('section_id') && (int) $request->input('section_id') !== (int) $level->section_id) {
            throw new AuthorizationException('A level cannot be moved to another section. Delete it and create it in the correct section.');
        }
        $submittedName = trim((string) $request->input('name'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_levels')->where('school_id', $context->id())->ignore($level->id)],
        ], ['name.unique' => "A level called {$submittedName} already exists in {$level->section?->name}. Choose a different name."]);
        $before = $level->only(['section_id', 'name']);
        $level->update(['name' => trim($data['name'])]);
        $audit->record($request->user(), 'academic_level_updated', $level, ['before' => $before, 'after' => $level->only(['section_id', 'name'])]);

        return redirect()->route('academics.levels.index')->with('status', 'Level updated. Existing records were not changed.');
    }

    public function destroyLevel(Request $request, AcademicLevel $level, SectionAccess $sections, AcademicDeleteGuard $guard, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeLevels($request);
        $sections->assertLevel($request->user(), $level->id);
        $guard->assertUnused($level->name, $guard->levelUsage($level), 'level');
        $before = $level->only(['section_id', 'name']);
        $audit->record($request->user(), 'academic_level_deleted', $level, ['before' => $before]);
        $level->delete();

        return redirect()->route('academics.levels.index')->with('status', 'Level deleted. No school history was removed.');
    }

    public function updateArm(Request $request, ClassArm $arm, TenantContext $context, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeArms($request, $arm, $sections);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('class_arms')->where('school_id', $context->id())->where('class_id', $arm->class_id)->ignore($arm->id)]]);
        $before = $arm->only(['class_id', 'name']);
        $arm->update(['name' => trim($data['name'])]);
        $audit->record($request->user(), 'class_arm_updated', $arm, ['before' => $before, 'after' => $arm->only(['class_id', 'name'])]);

        return redirect()->route('academics.classes.index')->with('status', 'Class arm renamed. Existing records were not changed.');
    }

    public function destroyArm(Request $request, ClassArm $arm, SectionAccess $sections, AcademicDeleteGuard $guard, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeArms($request, $arm, $sections);
        $guard->assertUnused($arm->schoolClass?->name.' '.$arm->name, $guard->armUsage($arm), 'arm');
        $before = $arm->only(['class_id', 'name']);
        $audit->record($request->user(), 'class_arm_deleted', $arm, ['before' => $before]);
        $arm->delete();

        return redirect()->route('academics.classes.index')->with('status', 'Class arm deleted. No school history was removed.');
    }

    public function updateSession(Request $request, AcademicSession $session, TenantContext $context, AuditRecorder $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_sessions')->where('school_id', $context->id())->ignore($session->id)],
            'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after:start_date'],
        ]);
        $before = $session->only(['name', 'start_date', 'end_date']);
        $session->update($data);
        $audit->record($request->user(), 'academic_session_updated', $session, ['before' => $before, 'after' => $session->only(['name', 'start_date', 'end_date'])]);

        return redirect()->route('academics.sessions.index')->with('status', 'Session updated. Existing records were not changed.');
    }

    public function destroySession(Request $request, AcademicSession $session, AcademicDeleteGuard $guard, AuditRecorder $audit): RedirectResponse
    {
        $this->assertNotCurrent($session->start_date, $session->end_date, 'session');
        $guard->assertUnused($session->name, $guard->sessionUsage($session), 'session');
        $session->load('terms');
        foreach ($session->terms as $term) {
            $this->assertNotCurrent($term->start_date, $term->end_date, 'term');
            $guard->assertUnused($term->name, $guard->termUsage($term), 'session');
        }
        $audit->record($request->user(), 'academic_session_deleted', $session, ['before' => $session->only(['name', 'start_date', 'end_date']), 'term_ids' => $session->terms->pluck('id')->all()]);
        $session->delete();

        return redirect()->route('academics.sessions.index')->with('status', 'Session and its unused terms deleted. Nothing else was removed.');
    }

    public function updateTerm(Request $request, AcademicTerm $term, TenantContext $context, AuditRecorder $audit): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', $context->id())],
            'name' => ['required', 'string', 'max:100', Rule::unique('terms')->where('school_id', $context->id())->where('session_id', $request->input('session_id'))->ignore($term->id)],
            'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after:start_date'],
        ]);
        $before = $term->only(['session_id', 'name', 'start_date', 'end_date']);
        $term->update($data);
        $audit->record($request->user(), 'academic_term_updated', $term, ['before' => $before, 'after' => $term->only(['session_id', 'name', 'start_date', 'end_date'])]);

        return redirect()->route('academics.sessions.index')->with('status', 'Term updated. Existing records were not changed.');
    }

    public function destroyTerm(Request $request, AcademicTerm $term, AcademicDeleteGuard $guard, AuditRecorder $audit): RedirectResponse
    {
        $this->assertNotCurrent($term->start_date, $term->end_date, 'term');
        $guard->assertUnused($term->name, $guard->termUsage($term), 'term');
        $audit->record($request->user(), 'academic_term_deleted', $term, ['before' => $term->only(['session_id', 'name', 'start_date', 'end_date'])]);
        $term->delete();

        return redirect()->route('academics.sessions.index')->with('status', 'Term deleted. No school history was removed.');
    }

    public function storeSubject(Request $request, TenantContext $context, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeSubjects($request);
        if ($request->user()->can('manage_academics')) {
            $sectionData = $request->validate([
                'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $context->id())],
            ]);
            $sectionId = (int) $sectionData['section_id'];
        } else {
            $sectionId = (int) ($sections->sectionIds($request->user())[0] ?? 0);
            if ($request->has('section_id') && (int) $request->input('section_id') !== $sectionId) {
                throw new AuthorizationException('A head cannot create a subject in another section.');
            }
        }
        $sections->assertSection($request->user(), $sectionId);
        $sectionName = Section::findOrFail($sectionId)->name;
        $submittedName = trim((string) $request->input('name'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('subjects')->where('school_id', $context->id())->where('section_id', $sectionId)],
            'group_label' => ['nullable', 'string', 'max:100'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ], ['name.unique' => "A subject called {$submittedName} already exists in {$sectionName}. Choose a different name."]);

        $subject = Subject::create(['section_id' => $sectionId, 'name' => trim($data['name']),
            'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'display_order' => (int) ($data['display_order'] ?? 0)]);
        $audit->record($request->user(), 'subject_created', $subject, ['after' => $subject->only(['section_id', 'name'])]);

        return redirect()->route('academics.setup', ['section' => $sectionId])->with('status', 'Subject added.');
    }

    public function updateSubject(Request $request, Subject $subject, TenantContext $context, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeSubjects($request);
        $sections->assertSubject($request->user(), $subject->id);
        if ($request->has('section_id') && (int) $request->input('section_id') !== (int) $subject->section_id) {
            throw new AuthorizationException('A subject cannot be moved to another section. Delete it and create it in the correct section.');
        }
        $sectionId = (int) $subject->section_id;
        $submittedName = trim((string) $request->input('name'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('subjects')->where('school_id', $context->id())->where('section_id', $sectionId)->ignore($subject->id)],
            'group_label' => ['nullable', 'string', 'max:100'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ], ['name.unique' => "A subject called {$submittedName} already exists in {$subject->section?->name}. Choose a different name."]);
        $before = $subject->only(['section_id', 'name']);
        $subject->update(['name' => trim($data['name']),
            'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'display_order' => (int) ($data['display_order'] ?? 0)]);
        $audit->record($request->user(), 'subject_updated', $subject, ['before' => $before, 'after' => $subject->only(['section_id', 'name'])]);

        return redirect()->route('academics.setup', ['section' => $sectionId])->with('status', 'Subject updated. Existing scores and history were not changed.');
    }

    public function destroySubject(Request $request, Subject $subject, SectionAccess $sections, SubjectManagement $management, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeSubjects($request);
        $sections->assertSubject($request->user(), $subject->id);
        $management->assertUnused($subject, 'deleted');
        $sectionId = (int) $subject->section_id;
        $before = $subject->only(['section_id', 'name']);
        $audit->record($request->user(), 'subject_deleted', $subject, ['before' => $before]);
        $subject->delete();

        return redirect()->route('academics.setup', ['section' => $sectionId])->with('status', 'Subject deleted. No school history was removed.');
    }

    public function attachSubject(Request $request, TenantContext $context, SectionAccess $sections, SubjectReferences $references): RedirectResponse
    {
        $this->authorizeSubjects($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('school_id', $context->id())],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('school_id', $context->id())],
        ]);

        SchoolClass::findOrFail($data['class_id']);
        Subject::findOrFail($data['subject_id']);
        $sections->assertClass($request->user(), (int) $data['class_id']);
        $sections->assertSubject($request->user(), (int) $data['subject_id']);
        $references->assertClassSubjectSection((int) $data['class_id'], (int) $data['subject_id']);
        ClassSubject::firstOrCreate($data);

        return redirect()->route('academics.setup', ['view' => 'class-subjects', 'section' => SchoolClass::find($data['class_id'])?->level?->section_id])
            ->with('status', 'Subject added to class.');
    }

    public function detachSubject(Request $request, ClassSubject $assignment, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeSubjects($request);
        $assignment->load(['schoolClass.level', 'subject']);
        $sections->assertClass($request->user(), $assignment->class_id);
        $sections->assertSubject($request->user(), $assignment->subject_id);
        $teacherCount = TeacherSubjectAssignment::where('class_id', $assignment->class_id)
            ->where('subject_id', $assignment->subject_id)->count();
        $resultCount = Result::query()->where('subject_id', $assignment->subject_id)
            ->whereHas('classArm', fn ($query) => $query->where('class_id', $assignment->class_id))->count();
        if ($teacherCount > 0 || $resultCount > 0) {
            throw ValidationException::withMessages([
                'class_subject' => "This subject cannot be removed from the class because it has {$teacherCount} teacher assignment(s) and {$resultCount} result(s). Remove the teacher assignment first; results are never deleted.",
            ]);
        }
        $before = $assignment->only(['class_id', 'subject_id']);
        $sectionId = $assignment->schoolClass?->level?->section_id;
        $audit->record($request->user(), 'class_subject_removed', $assignment, ['before' => $before]);
        $assignment->delete();

        return redirect()->route('academics.setup', ['view' => 'class-subjects', 'section' => $sectionId])
            ->with('status', 'Subject removed from this class.');
    }

    public function previewBulkSubjectCreate(Request $request, SectionAccess $sections): RedirectResponse
    {
        $plan = $this->bulkSubjectCreatePlan($request, $sections);

        return back()->withInput()->with('subject_bulk_preview', $plan);
    }

    public function applyBulkSubjectCreate(Request $request, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $plan = $this->bulkSubjectCreatePlan($request, $sections);
        $created = [];
        foreach ($plan['create'] as $name) {
            $created[] = Subject::create(['section_id' => $plan['section_id'], 'name' => $name,
                'group_label' => $plan['group_label'], 'display_order' => 0])->id;
        }
        $audit->record($request->user(), 'subjects_bulk_created', null, [
            'section_id' => $plan['section_id'], 'created' => count($created), 'skipped' => count($plan['existing']),
        ]);

        return redirect()->route('academics.setup', ['section' => $plan['section_id']])
            ->with('status', count($created).' subject'.(count($created) === 1 ? '' : 's').' added; '.count($plan['existing']).' already existed.');
    }

    public function previewClassSubjectCopy(Request $request, SectionAccess $sections): RedirectResponse
    {
        return back()->withInput()->with('class_subject_copy_preview', $this->classSubjectCopyPlan($request, $sections));
    }

    public function applyClassSubjectCopy(Request $request, SectionAccess $sections, AuditRecorder $audit): RedirectResponse
    {
        $plan = $this->classSubjectCopyPlan($request, $sections);
        foreach ($plan['add_ids'] as $subjectId) {
            ClassSubject::firstOrCreate(['class_id' => $plan['target_id'], 'subject_id' => $subjectId]);
        }
        $audit->record($request->user(), 'class_subjects_copied', null, [
            'section_id' => $plan['section_id'], 'source_class_id' => $plan['source_id'], 'target_class_id' => $plan['target_id'],
            'added' => count($plan['add_ids']), 'skipped' => $plan['skipped'],
        ]);

        return redirect()->route('academics.setup', ['view' => 'class-subjects', 'section' => $plan['section_id']])
            ->with('status', count($plan['add_ids']).' subject'.(count($plan['add_ids']) === 1 ? '' : 's').' copied; '.$plan['skipped'].' already existed.');
    }

    private function bulkSubjectCreatePlan(Request $request, SectionAccess $sections): array
    {
        $this->authorizeSubjects($request);
        $data = $request->validate(['section_id' => ['nullable', 'integer'], 'group_label' => ['nullable', 'string', 'max:100'],
            'names' => ['required', 'string', 'max:5000']]);
        $sectionId = $request->user()->can('manage_academics')
            ? (int) ($data['section_id'] ?? 0) : (int) ($sections->sectionIds($request->user())[0] ?? 0);
        $sections->assertSection($request->user(), $sectionId);
        if ($request->filled('section_id') && (int) $request->input('section_id') !== $sectionId) {
            throw new AuthorizationException('You cannot add subjects outside your Section.');
        }
        $names = collect(preg_split('/\R/u', $data['names']) ?: [])->map(fn ($name) => trim((string) $name))->filter()
            ->unique(fn ($name) => mb_strtolower($name))->values();
        if ($names->count() > 50) {
            throw ValidationException::withMessages(['names' => 'Add at most 50 subject names at once.']);
        }
        $existing = Subject::where('section_id', $sectionId)->whereIn(DB::raw('LOWER(name)'), $names->map(fn ($name) => mb_strtolower($name)))
            ->pluck('name');
        $existingKeys = $existing->map(fn ($name) => mb_strtolower($name));

        return ['section_id' => $sectionId, 'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'create' => $names->reject(fn ($name) => $existingKeys->contains(mb_strtolower($name)))->all(), 'existing' => $existing->all()];
    }

    private function classSubjectCopyPlan(Request $request, SectionAccess $sections): array
    {
        $this->authorizeSubjects($request);
        $data = $request->validate(['source_class_id' => ['required', 'integer'], 'target_class_id' => ['required', 'integer', 'different:source_class_id']]);
        $source = SchoolClass::with('level')->findOrFail($data['source_class_id']);
        $target = SchoolClass::with('level')->findOrFail($data['target_class_id']);
        $sections->assertClass($request->user(), $source->id);
        $sections->assertClass($request->user(), $target->id);
        if ((int) $source->level?->section_id !== (int) $target->level?->section_id) {
            throw new AuthorizationException('Source and target Classes must belong to the same Section.');
        }
        $sourceIds = ClassSubject::where('class_id', $source->id)->pluck('subject_id');
        $existing = ClassSubject::where('class_id', $target->id)->whereIn('subject_id', $sourceIds)->pluck('subject_id');

        return ['section_id' => (int) $source->level->section_id, 'source_id' => $source->id, 'target_id' => $target->id,
            'source_name' => $source->name, 'target_name' => $target->name, 'add_ids' => $sourceIds->diff($existing)->values()->all(), 'skipped' => $existing->count()];
    }

    private function authorizeLevels(Request $request): void
    {
        abort_unless($request->user()->can('manage_academics') || $request->user()->can('manage_section_levels'), 403);
    }

    private function authorizeArms(Request $request, ClassArm $arm, SectionAccess $sections): void
    {
        abort_unless($request->user()->can('manage_academics') || $request->user()->can('manage_section_arms'), 403);
        $sections->assertClassArm($request->user(), $arm->id);
    }

    private function authorizeSubjects(Request $request): void
    {
        abort_unless($request->user()->can('manage_academics') || $request->user()->can('manage_section_subjects'), 403);
    }

    private function assertNotCurrent($startDate, $endDate, string $type): void
    {
        $today = today('Africa/Lagos');
        if ($today->betweenIncluded($startDate, $endDate)) {
            throw ValidationException::withMessages([$type => 'The current '.$type.' cannot be deleted. Create or select a later '.$type.' first.']);
        }
    }
}
