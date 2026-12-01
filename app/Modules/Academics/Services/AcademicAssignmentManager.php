<?php

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\AcademicLevel;
use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Models\TeacherSubjectAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Notifications\Services\InAppNotifications;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicAssignmentManager
{
    public const SUBJECT_PERMISSION = 'manage_section_subjects';

    public const TEACHER_PERMISSION = 'manage_section_teacher_assignments';

    public function scope(User $actor, string $area, ?int $requestedSectionId = null): array
    {
        $adminPermission = $area === 'subjects' ? 'manage_academics' : 'manage_result_settings';
        $headPermission = $area === 'subjects' ? self::SUBJECT_PERMISSION : self::TEACHER_PERMISSION;
        $canViewAll = $actor->can('view_all_sections') && $actor->can($adminPermission);

        if (! $canViewAll && ! $actor->can($headPermission)) {
            throw new AuthorizationException('You do not have access to this assignment page.');
        }

        if ($canViewAll) {
            $sections = Section::orderBy('name')->limit(100)->get();
            $sectionId = $requestedSectionId ?: $sections->first()?->id;
            if ($sectionId !== null) {
                app(SectionAccess::class)->assertSection($actor, $sectionId);
            }
        } else {
            $sectionIds = app(SectionAccess::class)->sectionIds($actor);
            $sections = Section::whereIn('id', $sectionIds)->orderBy('name')->limit(100)->get();
            $sectionId = $sections->first()?->id;
            if ($requestedSectionId !== null && $requestedSectionId !== $sectionId) {
                throw new AuthorizationException('You cannot switch to another section.');
            }
        }

        return [
            'canViewAll' => $canViewAll,
            'sections' => $sections,
            'section' => $sectionId ? $sections->firstWhere('id', $sectionId) : null,
            'sectionId' => $sectionId,
            'hasSection' => $canViewAll || $sectionId !== null,
        ];
    }

    public function catalog(User $actor, string $area, ?int $requestedSectionId = null): array
    {
        $scope = $this->scope($actor, $area, $requestedSectionId);
        $sectionId = $scope['sectionId'];
        $levels = collect();
        $classes = collect();

        if ($sectionId) {
            $levels = AcademicLevel::where('section_id', $sectionId)
                ->with(['classes' => fn ($query) => $query->with(['department', 'classSubjects.subject', 'arms.formTeacher'])
                    ->orderByRaw('position is null')->orderBy('position')->orderBy('name')])
                ->orderBy('name')->limit(100)->get();
            $classes = $levels->flatMap->classes->values();
        }

        return [
            ...$scope,
            'levels' => $levels,
            'classes' => $classes,
            'subjects' => Subject::when($sectionId, fn ($query) => $query->where('section_id', $sectionId))
                ->orderByRaw("CASE WHEN group_label IS NULL OR group_label = '' THEN 1 ELSE 0 END")
                ->orderBy('group_label')->orderBy('display_order')->orderBy('name')->limit(100)->get(),
        ];
    }

    public function teacherCatalog(User $actor, ?int $requestedSectionId = null): array
    {
        $catalog = $this->catalog($actor, 'teachers', $requestedSectionId);
        $catalog['teacherGroups'] = $catalog['sectionId']
            ? app(SectionTeacherDirectory::class)->candidates($catalog['sectionId'], SectionTeacherDirectory::SUBJECT_PERMISSIONS, $catalog['canViewAll'])
            : ['section' => collect(), 'other' => collect(), 'all' => collect()];
        $catalog['teachers'] = $catalog['teacherGroups']['all'];
        $catalog['formTeacherGroups'] = $catalog['sectionId']
            ? app(SectionTeacherDirectory::class)->candidates($catalog['sectionId'], SectionTeacherDirectory::FORM_PERMISSION, $catalog['canViewAll'])
            : ['section' => collect(), 'other' => collect(), 'all' => collect()];
        $catalog['assignments'] = TeacherSubjectAssignment::with(['user', 'schoolClass', 'subject'])->whereIn('class_id', $catalog['classes']->pluck('id'))
            ->get(['id', 'user_id', 'class_id', 'subject_id']);
        $catalog['resultCounts'] = $this->resultCounts($catalog['classes']->pluck('id'));
        $catalog['activeResultCounts'] = $this->activeResultCounts($catalog['classes']->pluck('id'));

        return $catalog;
    }

    public function previewBulkSubjects(User $actor, int $sectionId, int $levelId, ?int $departmentId, array $classIds, array $subjectIds): array
    {
        return $this->bulkSubjectPlan($actor, $sectionId, $levelId, $departmentId, $classIds, $subjectIds);
    }

    public function applyBulkSubjects(User $actor, int $sectionId, int $levelId, ?int $departmentId, array $classIds, array $subjectIds): array
    {
        return DB::transaction(function () use ($actor, $sectionId, $levelId, $departmentId, $classIds, $subjectIds): array {
            $plan = $this->bulkSubjectPlan($actor, $sectionId, $levelId, $departmentId, $classIds, $subjectIds, true);
            foreach ($plan['pairsToAdd'] as $pair) {
                ClassSubject::firstOrCreate($pair);
            }

            return collect($plan)->except('pairsToAdd')->all();
        });
    }

    public function previewTeacher(User $actor, int $sectionId, int $teacherId, array $pairKeys): array
    {
        return $this->teacherPlan($actor, $sectionId, $teacherId, $pairKeys);
    }

    public function applyTeacher(User $actor, int $sectionId, int $teacherId, array $pairKeys): array
    {
        return DB::transaction(function () use ($actor, $sectionId, $teacherId, $pairKeys): array {
            $plan = $this->teacherPlan($actor, $sectionId, $teacherId, $pairKeys, true);
            $this->persistTeacherPlan($plan, $actor, $teacherId, $sectionId);

            return collect($plan)->except(['removeRows', 'addPairs'])->all();
        });
    }

    public function previewClass(User $actor, int $sectionId, int $classId, array $teacherBySubject): array
    {
        return $this->classPlan($actor, $sectionId, $classId, $teacherBySubject);
    }

    public function applyClass(User $actor, int $sectionId, int $classId, array $teacherBySubject): array
    {
        return DB::transaction(function () use ($actor, $sectionId, $classId, $teacherBySubject): array {
            $plan = $this->classPlan($actor, $sectionId, $classId, $teacherBySubject, true);
            $this->persistTeacherPlan($plan, $actor);

            return collect($plan)->except(['removeRows', 'addPairs'])->all();
        });
    }

    public function saveTeacherAssignment(User $actor, int $sectionId, int $classId, int $subjectId, int $teacherId): TeacherSubjectAssignment
    {
        $catalog = $this->teacherCatalog($actor, $sectionId);
        $class = $catalog['classes']->firstWhere('id', $classId);
        if (! $class) {
            throw new AuthorizationException('Choose a class in your section.');
        }
        if (! Subject::whereKey($subjectId)->where('section_id', $sectionId)->exists()
            || ! ClassSubject::where('class_id', $classId)->where('subject_id', $subjectId)->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'Choose a subject already offered by this class.']);
        }
        if (! $catalog['teachers']->contains('id', $teacherId)) {
            throw ValidationException::withMessages(['teacher_id' => 'Choose an active teacher allowed for this section.']);
        }

        return DB::transaction(function () use ($actor, $classId, $subjectId, $teacherId): TeacherSubjectAssignment {
            $existing = TeacherSubjectAssignment::where('class_id', $classId)->where('subject_id', $subjectId)
                ->lockForUpdate()->get();
            if ($existing->count() === 1 && (int) $existing->first()->user_id === $teacherId) {
                return $existing->first();
            }
            $previous = $existing->pluck('user_id')->all();
            TeacherSubjectAssignment::whereKey($existing->pluck('id'))->delete();
            $assignment = TeacherSubjectAssignment::create([
                'user_id' => $teacherId, 'class_id' => $classId, 'subject_id' => $subjectId,
            ]);
            app(AuditRecorder::class)->record($actor, 'teacher_subject_assignment_changed', $assignment, [
                'class_id' => $classId, 'subject_id' => $subjectId,
                'previous_user_ids' => $previous, 'new_user_id' => $teacherId,
            ]);

            return $assignment;
        });
    }

    public function removeTeacherAssignment(User $actor, int $sectionId, int $assignmentId, bool $confirmedResults): array
    {
        $this->scope($actor, 'teachers', $sectionId);
        $assignment = TeacherSubjectAssignment::with(['schoolClass.level', 'subject'])->findOrFail($assignmentId);
        if ((int) $assignment->schoolClass?->level?->section_id !== $sectionId
            || (int) $assignment->subject?->section_id !== $sectionId) {
            throw new AuthorizationException('You cannot remove an assignment outside your section.');
        }
        $count = (int) ($this->resultCounts(collect([$assignment->class_id]))[$assignment->class_id.':'.$assignment->subject_id] ?? 0);
        if ($count > 0 && ! $confirmedResults) {
            throw ValidationException::withMessages([
                'confirm_results' => "Confirm that you understand {$count} linked results stay on record and this teacher loses assignment-based access to them.",
            ]);
        }
        $snapshot = $assignment->only(['id', 'user_id', 'class_id', 'subject_id']);
        DB::transaction(function () use ($assignment, $actor, $snapshot, $count): void {
            $assignment->delete();
            app(AuditRecorder::class)->record($actor, 'teacher_subject_assignment_changed', null, [
                'class_id' => $snapshot['class_id'], 'subject_id' => $snapshot['subject_id'],
                'previous_user_ids' => [$snapshot['user_id']], 'new_user_id' => null,
                'linked_results' => $count,
            ]);
        });

        return [...$snapshot, 'result_count' => $count];
    }

    private function bulkSubjectPlan(User $actor, int $sectionId, int $levelId, ?int $departmentId, array $classIds, array $subjectIds, bool $lock = false): array
    {
        $this->scope($actor, 'subjects', $sectionId);
        $level = AcademicLevel::whereKey($levelId)->where('section_id', $sectionId)->first();
        if (! $level) {
            throw new AuthorizationException('Choose a level in your section.');
        }

        if (! SchoolClass::where('academic_level_id', $levelId)->whereNotNull('department_id')->exists()) {
            $departmentId = null;
        }

        $classIds = $this->ids($classIds);
        $subjectIds = $this->ids($subjectIds);
        if ($classIds === []) {
            throw ValidationException::withMessages(['class_ids' => 'Choose at least one class.']);
        }
        if ($subjectIds === []) {
            throw ValidationException::withMessages(['subject_ids' => 'Choose at least one subject.']);
        }

        $classQuery = SchoolClass::where('academic_level_id', $levelId)->whereIn('id', $classIds);
        if ($departmentId !== null) {
            $classQuery->where('department_id', $departmentId);
        }
        $classes = $classQuery->orderBy('name')->get(['id', 'name']);
        if ($classes->count() !== count($classIds)) {
            throw new AuthorizationException('Every selected class must belong to the chosen level and section.');
        }
        $subjects = Subject::where('section_id', $sectionId)->whereIn('id', $subjectIds)->orderBy('name')->get(['id', 'name']);
        if ($subjects->count() !== count($subjectIds)) {
            throw new AuthorizationException('One or more selected subjects do not belong to this section.');
        }

        $existingQuery = ClassSubject::whereIn('class_id', $classIds)->whereIn('subject_id', $subjectIds);
        if ($lock) {
            $existingQuery->lockForUpdate();
        }
        $existing = $existingQuery->get()->keyBy(fn ($row) => $row->class_id.':'.$row->subject_id);
        $pairsToAdd = [];
        $perClass = [];
        foreach ($classes as $class) {
            $add = 0;
            $skip = 0;
            foreach ($subjects as $subject) {
                if ($existing->has($class->id.':'.$subject->id)) {
                    $skip++;
                } else {
                    $add++;
                    $pairsToAdd[] = ['class_id' => $class->id, 'subject_id' => $subject->id];
                }
            }
            $perClass[] = ['class' => $class->name, 'add' => $add, 'skipped' => $skip];
        }

        return [
            'added' => count($pairsToAdd),
            'skipped' => $existing->count(),
            'failed' => 0,
            'classes' => $classes->count(),
            'perClass' => $perClass,
            'pairsToAdd' => $pairsToAdd,
        ];
    }

    private function teacherPlan(User $actor, int $sectionId, int $teacherId, array $pairKeys, bool $lock = false): array
    {
        $catalog = $this->teacherCatalog($actor, $sectionId);
        $teacher = $catalog['teachers']->firstWhere('id', $teacherId);
        if (! $teacher) {
            throw ValidationException::withMessages(['teacher_id' => 'Choose a teacher.']);
        }

        $offered = $this->offeredPairs($catalog['classes']);
        $this->assertNoOutsideSubjects($sectionId, $pairKeys);
        $this->assertNoOutsideClasses($actor, $sectionId, $pairKeys);
        $parsed = collect($pairKeys)->map(fn ($key) => $this->parsePair((string) $key));
        if ($parsed->contains(null)) {
            throw ValidationException::withMessages(['pairs' => 'One selected class and subject pair is invalid.']);
        }
        $desired = $parsed->keyBy(fn (array $pair) => $pair['class_id'].':'.$pair['subject_id']);
        if ($desired->keys()->contains(fn (string $key): bool => ! $offered->has($key))) {
            throw ValidationException::withMessages(['pairs' => 'Every selected subject must already be offered by its class.']);
        }

        $existingQuery = TeacherSubjectAssignment::where('user_id', $teacherId)->whereIn('class_id', $catalog['classes']->pluck('id'));
        if ($lock) {
            $existingQuery->lockForUpdate();
        }
        $existing = $existingQuery->get()->keyBy(fn ($row) => $row->class_id.':'.$row->subject_id);
        $existingByPair = collect($existing->all());
        $addPairs = $desired->except($existing->keys())->values()
            ->map(fn (array $pair): array => ['user_id' => $teacherId, ...$pair]);
        $removeRows = $existingByPair->except($desired->keys())->values();
        $this->assertPairsUnassigned($teacherId, $addPairs);

        return $this->teacherPlanResult($addPairs, $removeRows, $desired->intersectByKeys($existingByPair)->count(), $catalog, $teacher->name);
    }

    private function classPlan(User $actor, int $sectionId, int $classId, array $teacherBySubject, bool $lock = false): array
    {
        $catalog = $this->teacherCatalog($actor, $sectionId);
        $class = $catalog['classes']->firstWhere('id', $classId);
        if (! $class) {
            throw new AuthorizationException('Choose a class in your section.');
        }
        $teacherIds = $catalog['teachers']->pluck('id')->map(fn ($id) => (int) $id)->all();
        $offeredIds = Subject::where('section_id', $sectionId)
            ->whereIn('id', $class->classSubjects->pluck('subject_id'))->pluck('id')->map(fn ($id) => (int) $id);
        $desired = collect($teacherBySubject)->mapWithKeys(function ($teacherId, $subjectId) use ($offeredIds, $teacherIds): array {
            $subjectId = (int) $subjectId;
            if (! $offeredIds->contains($subjectId)) {
                return [];
            }
            $teacherId = $teacherId === null || $teacherId === '' ? null : (int) $teacherId;
            if ($teacherId !== null && ! in_array($teacherId, $teacherIds, true)) {
                throw ValidationException::withMessages(['teachers' => 'Choose a teacher from this school.']);
            }

            return [$subjectId => $teacherId];
        });

        $existingQuery = TeacherSubjectAssignment::where('class_id', $classId)->whereIn('subject_id', $offeredIds);
        if ($lock) {
            $existingQuery->lockForUpdate();
        }
        $existing = $existingQuery->get()->groupBy('subject_id');
        $addPairs = collect();
        $removeRows = collect();
        $unchanged = 0;
        foreach ($offeredIds as $subjectId) {
            $rows = $existing->get($subjectId, collect());
            $wanted = $desired->get($subjectId);
            if ($wanted === null) {
                $removeRows = $removeRows->merge($rows);
            } elseif ($rows->contains('user_id', $wanted)) {
                $unchanged++;
            } elseif ($rows->isNotEmpty()) {
                $removeRows = $removeRows->merge($rows);
                $addPairs->push(['user_id' => $wanted, 'class_id' => $classId, 'subject_id' => $subjectId]);
            } else {
                $addPairs->push(['user_id' => $wanted, 'class_id' => $classId, 'subject_id' => $subjectId]);
            }
        }

        return $this->teacherPlanResult($addPairs, $removeRows, $unchanged, $catalog, $class->name);
    }

    private function teacherPlanResult(Collection $addPairs, Collection $removeRows, int $unchanged, array $catalog, string $label): array
    {
        $classes = $catalog['classes']->keyBy('id');
        $subjects = $catalog['subjects']->keyBy('id');
        $teachers = $catalog['teachers']->keyBy('id');
        $resultCounts = $catalog['activeResultCounts'] ?? $this->activeResultCounts($catalog['classes']->pluck('id'));
        $changes = $addPairs->map(fn (array $pair) => [
            'type' => 'add',
            'class' => $classes->get($pair['class_id'])?->name,
            'subject' => $subjects->get($pair['subject_id'])?->name,
            'teacher' => isset($pair['user_id']) ? $teachers->get($pair['user_id'])?->name : $label,
            'result_count' => $resultCounts[$pair['class_id'].':'.$pair['subject_id']] ?? 0,
        ])->merge($removeRows->map(fn ($row) => [
            'type' => 'remove',
            'class' => $classes->get($row->class_id)?->name,
            'subject' => $subjects->get($row->subject_id)?->name,
            'teacher' => $teachers->get($row->user_id)?->name ?? $label,
            'result_count' => $resultCounts[$row->class_id.':'.$row->subject_id] ?? 0,
        ]))->values()->all();

        return [
            'added' => $addPairs->count(),
            'removed' => $removeRows->count(),
            'unchanged' => $unchanged,
            'label' => $label,
            'changes' => $changes,
            'addPairs' => $addPairs->values()->all(),
            'removeRows' => $removeRows->values(),
            'affected_results' => collect($changes)->where('type', 'remove')->sum('result_count'),
        ];
    }

    private function persistTeacherPlan(array $plan, User $actor, ?int $teacherId = null, ?int $sectionId = null): void
    {
        $removeRows = collect($plan['removeRows']);
        $addPairs = collect($plan['addPairs']);
        $keys = $removeRows->map(fn ($row): string => $row->class_id.':'.$row->subject_id)
            ->merge($addPairs->map(fn (array $pair): string => $pair['class_id'].':'.$pair['subject_id']))->unique();
        $changes = $keys->map(function (string $key) use ($removeRows, $addPairs): array {
            [$classId, $subjectId] = array_map('intval', explode(':', $key));
            $new = $addPairs->first(fn (array $pair): bool => $pair['class_id'] === $classId && $pair['subject_id'] === $subjectId);

            return [
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'previous_user_ids' => $removeRows->filter(fn ($row): bool => $row->class_id === $classId && $row->subject_id === $subjectId)->pluck('user_id')->all(),
                'new_user_id' => $new['user_id'] ?? null,
            ];
        });

        TeacherSubjectAssignment::whereIn('id', $removeRows->pluck('id'))->delete();
        foreach ($addPairs as $pair) {
            TeacherSubjectAssignment::firstOrCreate($pair);
        }
        if ($changes->isEmpty()) {
            return;
        }
        if ($teacherId !== null) {
            app(AuditRecorder::class)->record($actor, 'teacher_subject_assignments_changed', null, [
                'teacher_user_id' => $teacherId,
                'section_id' => $sectionId,
                'added' => $changes->whereNotNull('new_user_id')->values()->all(),
                'removed' => $changes->whereNull('new_user_id')->values()->all(),
            ], 'Academics', 'Updated a teacher\'s subject and class assignments.');
            $added = (int) $plan['added'];
            $removed = (int) $plan['removed'];
            app(InAppNotifications::class)->send(
                [$teacherId],
                'Teaching assignments updated',
                "Your teaching assignments changed: {$added} added, {$removed} removed.",
                route('results.index', ['workspace' => 'teaching'], false),
            );

            return;
        }
        foreach ($changes as $change) {
            app(AuditRecorder::class)->record($actor, 'teacher_subject_assignment_changed', null, $change);
        }
    }

    private function activeResultCounts(Collection $classIds): Collection
    {
        $term = app(AcademicCalendar::class)->currentTerm();
        if (! $term || $classIds->isEmpty()) {
            return collect();
        }

        return Result::query()->join('class_arms', function ($join): void {
            $join->on('class_arms.id', '=', 'results.class_arm_id')->on('class_arms.school_id', '=', 'results.school_id');
        })->where('results.term_id', $term->id)
            ->whereIn('results.status', ['Draft', 'Submitted', 'Rejected'])
            ->whereIn('class_arms.class_id', $classIds)
            ->selectRaw('class_arms.class_id, results.subject_id, count(results.id) as aggregate')
            ->groupBy('class_arms.class_id', 'results.subject_id')->get()
            ->mapWithKeys(fn ($row): array => [$row->class_id.':'.$row->subject_id => (int) $row->aggregate]);
    }

    private function resultCounts(Collection $classIds): Collection
    {
        return Result::query()->join('class_arms', function ($join): void {
            $join->on('class_arms.id', '=', 'results.class_arm_id')->on('class_arms.school_id', '=', 'results.school_id');
        })->whereIn('class_arms.class_id', $classIds)->selectRaw('class_arms.class_id, results.subject_id, count(results.id) as aggregate')
            ->groupBy('class_arms.class_id', 'results.subject_id')->get()
            ->mapWithKeys(fn ($row): array => [$row->class_id.':'.$row->subject_id => (int) $row->aggregate]);
    }

    private function offeredPairs(Collection $classes): Collection
    {
        return $classes->flatMap(fn (SchoolClass $class) => $class->classSubjects->map(fn (ClassSubject $item) => [
            'class_id' => $class->id,
            'subject_id' => $item->subject_id,
        ]))->keyBy(fn (array $pair) => $pair['class_id'].':'.$pair['subject_id']);
    }

    private function assertPairsUnassigned(int $teacherId, Collection $pairs): void
    {
        foreach ($pairs as $pair) {
            if (TeacherSubjectAssignment::where('class_id', $pair['class_id'])->where('subject_id', $pair['subject_id'])
                ->where('user_id', '!=', $teacherId)->exists()) {
                throw ValidationException::withMessages(['pairs' => 'One selected class subject already has a teacher. Remove that assignment first.']);
            }
        }
    }

    private function assertNoOutsideClasses(User $actor, int $sectionId, array $pairKeys): void
    {
        foreach ($pairKeys as $key) {
            $pair = $this->parsePair((string) $key);
            if ($pair && ! SchoolClass::whereKey($pair['class_id'])->whereHas('level', fn (Builder $query) => $query->where('section_id', $sectionId))->exists()) {
                throw new AuthorizationException('You cannot assign a teacher outside your section.');
            }
        }
    }

    private function assertNoOutsideSubjects(int $sectionId, array $pairKeys): void
    {
        foreach ($pairKeys as $key) {
            $pair = $this->parsePair((string) $key);
            if ($pair && ! Subject::whereKey($pair['subject_id'])->where('section_id', $sectionId)->exists()) {
                throw new AuthorizationException('You cannot assign a subject from another section.');
            }
        }
    }

    private function parsePair(string $key): ?array
    {
        if (! preg_match('/^(\d+):(\d+)$/', $key, $matches)) {
            return null;
        }

        return ['class_id' => (int) $matches[1], 'subject_id' => (int) $matches[2]];
    }

    private function ids(array $values): array
    {
        return collect($values)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }
}
