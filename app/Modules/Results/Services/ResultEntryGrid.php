<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Services\AcademicCalendar;
use App\Modules\Academics\Services\ResultTeachingAssignments;
use App\Modules\Academics\Services\TeacherFacingLabel;
use App\Modules\Admissions\Models\Student;
use App\Modules\CBT\Models\Exam;
use App\Modules\Core\Models\User;
use App\Modules\Results\Models\GradeBand;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ResultEntryGrid
{
    public function subject(User $actor, int $classId, int $subjectId): array
    {
        abort_unless(app(ResultEntryMode::class)->forClass($classId) === ResultEntryMode::SUBJECT_TEACHERS, 403);
        $assignment = app(ResultTeachingAssignments::class)->assignedPair($actor, $classId, $subjectId);
        if (! $assignment) {
            throw new AuthorizationException('You are not assigned to this subject and class.');
        }

        return $this->grid($actor, $classId, $subjectId, null, $assignment);
    }

    public function classSubject(User $actor, int $armId, int $subjectId): array
    {
        $arm = $this->classManagerArm($actor, $armId);
        if (! ClassSubject::where('class_id', $arm->class_id)->where('subject_id', $subjectId)->exists()) {
            throw new AuthorizationException('That Subject is not offered by this Class.');
        }

        return $this->grid($actor, $arm->class_id, $subjectId, $arm->id);
    }

    public function overview(User $actor, int $armId): array
    {
        $arm = $this->classManagerArm($actor, $armId);
        $term = app(AcademicCalendar::class)->currentTerm();
        $students = Student::active()->with('user')->where('class_arm_id', $arm->id)->orderBy('id')->get();
        $subjects = $this->subjects($arm->class_id);
        $results = $term ? Result::with('items')->where('term_id', $term->id)->where('class_arm_id', $arm->id)
            ->whereIn('student_id', $students->pluck('id'))->whereIn('subject_id', $subjects->pluck('id'))
            ->get()->groupBy('student_id') : collect();

        return compact('arm', 'term', 'students', 'subjects', 'results') + [
            'armLabel' => app(TeacherFacingLabel::class)->arm($arm->schoolClass?->name, $arm->name),
        ];
    }

    public function pupil(User $actor, int $armId, int $studentId): array
    {
        $context = $this->overview($actor, $armId);
        $student = $context['students']->firstWhere('id', $studentId);
        if (! $student) {
            throw new AuthorizationException('That pupil is outside this managed arm.');
        }
        $results = $context['term'] ? Result::with('items.component')->where('term_id', $context['term']->id)
            ->where('student_id', $student->id)->whereIn('subject_id', $context['subjects']->pluck('id'))->get()->keyBy('subject_id') : collect();

        return array_merge($context, compact('student', 'results'));
    }

    public function saveSubject(User $actor, int $classId, int $subjectId, array $rows): int
    {
        $context = $this->subject($actor, $classId, $subjectId);

        return $this->saveRows($actor, $context, $rows, false);
    }

    public function saveClassSubject(User $actor, int $armId, int $subjectId, array $rows): int
    {
        $context = $this->classSubject($actor, $armId, $subjectId);

        return $this->saveRows($actor, $context, $rows, true);
    }

    public function submitSubject(User $actor, int $classId, int $subjectId, bool $confirmed): int
    {
        $context = $this->subject($actor, $classId, $subjectId);
        $results = $context['resultsByStudent']->filter(fn (Result $result) => $result->items->isNotEmpty() && in_array($result->status, ['Draft', 'Rejected'], true));
        $missing = $context['students']->whereNotIn('id', $results->keys());
        $this->assertWarningConfirmed($missing->pluck('user.name')->filter()->all(), $confirmed, 'pupils');
        foreach ($results as $result) {
            app(ResultWorkflow::class)->submitSubjectGrid($result, $actor);
        }

        return $results->count();
    }

    public function submitPupil(User $actor, int $armId, int $studentId, bool $confirmed): int
    {
        $context = $this->pupil($actor, $armId, $studentId);
        $results = $context['results']->filter(fn (Result $result) => $result->items->isNotEmpty() && in_array($result->status, ['Draft', 'Rejected'], true));
        if ($results->isEmpty()) {
            throw ValidationException::withMessages(['scores' => 'Enter at least one Subject score before submitting this pupil.']);
        }
        $missing = $context['subjects']->whereNotIn('id', $results->keys())->pluck('name')->all();
        $this->assertWarningConfirmed($missing, $confirmed, 'subjects');
        foreach ($results as $result) {
            app(ResultWorkflow::class)->submitAsClassManager($result, $actor);
        }

        return $results->count();
    }

    public function submitCompletePupils(User $actor, int $armId): array
    {
        $context = $this->overview($actor, $armId);
        $subjectIds = $context['subjects']->pluck('id')->sort()->values();
        $submittedPupils = 0;
        $submittedRows = 0;

        foreach ($context['students'] as $student) {
            $rows = $context['results']->get($student->id, collect())
                ->filter(fn (Result $result): bool => $result->items->isNotEmpty());
            if ($rows->pluck('subject_id')->sort()->values()->all() !== $subjectIds->all()
                || $rows->contains(fn (Result $result): bool => ! in_array($result->status, ['Draft', 'Rejected'], true))) {
                continue;
            }
            foreach ($rows as $result) {
                app(ResultWorkflow::class)->submitAsClassManager($result, $actor);
                $submittedRows++;
            }
            $submittedPupils++;
        }

        if ($submittedPupils === 0) {
            throw ValidationException::withMessages(['pupils' => 'No pupils have scores entered for every Subject.']);
        }

        return compact('submittedPupils', 'submittedRows');
    }

    private function grid(User $actor, int $classId, int $subjectId, ?int $armId, $assignment = null): array
    {
        $class = SchoolClass::with('level.section')->findOrFail($classId);
        $subject = Subject::findOrFail($subjectId);
        $term = app(AcademicCalendar::class)->currentTerm();
        $arms = ClassArm::where('class_id', $classId)->when($armId, fn ($query) => $query->whereKey($armId))->orderBy('name')->get();
        $students = Student::active()->with(['user', 'classArm'])->whereIn('class_arm_id', $arms->pluck('id'))->orderBy('id')->get();
        $template = $arms->first() ? app(ResultTemplateResolver::class)->forClassArm($arms->first()->id) : null;
        $results = $term ? Result::with(['items.component'])->where('term_id', $term->id)->where('subject_id', $subjectId)
            ->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id') : collect();
        $cbtComponentIds = $term ? Exam::where('class_id', $classId)->where('subject_id', $subjectId)->where('term_id', $term->id)
            ->whereNotNull('assessment_component_id')->whereHas('type', fn ($query) => $query->where('feeds_results', true))
            ->pluck('assessment_component_id')->unique()->values() : collect();

        return compact('assignment', 'class', 'subject', 'term', 'arms', 'students', 'template', 'cbtComponentIds') + [
            'pairLabel' => app(TeacherFacingLabel::class)->pair($subject->name, $class->name),
            'resultsByStudent' => $results,
            'bands' => $template ? GradeBand::where('grading_scheme_id', $template->grading_scheme_id)->orderBy('min_score')->get() : collect(),
        ];
    }

    private function saveRows(User $actor, array $context, array $rows, bool $classManager): int
    {
        if (! $context['term']) {
            throw ValidationException::withMessages(['term' => 'Score entry is unavailable because no current Term is configured.']);
        }
        $allowedStudents = $context['students']->keyBy('id');
        $count = 0;
        foreach ($rows as $studentId => $scores) {
            $studentId = (int) $studentId;
            if (! $allowedStudents->has($studentId) || ! is_array($scores)) {
                throw new AuthorizationException('A score row is outside this entry grid.');
            }
            $existing = $context['resultsByStudent']->get($studentId);
            $hasScore = collect($scores)->contains(fn ($score) => $score !== null && trim((string) $score) !== '');
            if (! $hasScore && ! $existing) {
                continue;
            }
            if ($classManager) {
                $this->saveStudentRow(fn () => app(ResultWorkflow::class)->saveClassManagerDraft(
                    $studentId, $context['subject']->id, $context['term']->id, $scores, $actor
                ), $allowedStudents[$studentId], $context, $scores);
            } else {
                $this->saveStudentRow(fn () => app(ResultWorkflow::class)->saveDraft(
                    $studentId, $context['subject']->id, $context['term']->id, $scores, $actor
                ), $allowedStudents[$studentId], $context, $scores);
            }
            $count++;
        }

        return $count;
    }

    private function saveStudentRow(callable $save, Student $student, array $context, array $scores): void
    {
        try {
            $save();
        } catch (ValidationException $exception) {
            $componentNames = $context['template']?->components
                ?->mapWithKeys(fn ($entry): array => [$entry->assessment_component_id => $entry->component?->name ?? 'component']) ?? collect();
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $componentId = (int) str($key)->afterLast('.')->value();
                $target = array_key_exists($componentId, $scores) ? "scores.{$student->id}.{$componentId}" : "scores.{$student->id}";
                $name = $componentNames[$componentId] ?? 'score';
                $errors[$target] = collect($messages)->map(fn (string $message): string => ($student->user?->name ?? 'Pupil').' — '.$name.': '.$message
                )->all();
            }
            throw ValidationException::withMessages($errors);
        }
    }

    private function classManagerArm(User $actor, int $armId): ClassArm
    {
        $arm = ClassArm::with('schoolClass.level.section')->whereKey($armId)->where('form_teacher_user_id', $actor->id)->first();
        if (! $arm || app(ResultEntryMode::class)->forSection($arm->schoolClass?->level?->section) !== ResultEntryMode::CLASS_MANAGERS) {
            throw new AuthorizationException('Only this arm\'s Class manager may enter its Results.');
        }

        return $arm;
    }

    private function subjects(int $classId): Collection
    {
        $subjects = Subject::whereIn('id', ClassSubject::where('class_id', $classId)->select('subject_id'))
            ->orderBy('display_order')->orderBy('name')->get();
        $groupOrder = $subjects->filter(fn (Subject $subject): bool => filled($subject->group_label))
            ->groupBy('group_label')->map(fn (Collection $group): int => (int) $group->min('display_order'));

        return $subjects->sortBy(fn (Subject $subject): string => implode('|', [
            filled($subject->group_label) ? '0' : '1',
            str_pad((string) ($groupOrder[$subject->group_label] ?? PHP_INT_MAX), 10, '0', STR_PAD_LEFT),
            str_pad((string) $subject->display_order, 10, '0', STR_PAD_LEFT),
            mb_strtolower($subject->name),
        ]))->values();
    }

    private function assertWarningConfirmed(array $missing, bool $confirmed, string $unit): void
    {
        if ($missing !== [] && ! $confirmed) {
            throw ValidationException::withMessages([
                'blank_confirmation' => count($missing).' '.$unit.' have no scores: '.implode(', ', array_slice($missing, 0, 10)).'. Confirm to submit anyway.',
            ]);
        }
    }
}
