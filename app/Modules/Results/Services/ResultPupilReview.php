<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Models\ClassSubject;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Services\AcademicCalendar;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Admissions\Models\Student;
use App\Modules\Core\Models\User;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResultPupilReview
{
    public function listing(User $actor): array
    {
        Gate::forUser($actor)->authorize('approve_results');
        $term = app(AcademicCalendar::class)->currentTerm();
        $query = Result::with(['classArm.schoolClass.level.section', 'submittedBy', 'subject'])->where('status', 'Submitted');
        app(SectionAccess::class)->scopeResults($query, $actor);
        if ($term) {
            $query->where('term_id', $term->id);
        } else {
            $query->whereRaw('1 = 0');
        }
        $results = $query->get()->filter(fn (Result $result): bool => app(ResultEntryMode::class)->forSection($result->classArm?->schoolClass?->level?->section) === ResultEntryMode::CLASS_MANAGERS);
        $students = Student::with('user')->whereIn('id', $results->pluck('student_id'))->get()->keyBy('id');
        $classIds = $results->map(fn (Result $result) => $result->classArm?->class_id)->filter()->unique();
        $subjectNames = Subject::whereIn('id', ClassSubject::whereIn('class_id', $classIds)->select('subject_id'))->pluck('name', 'id');
        $subjectsByClass = ClassSubject::whereIn('class_id', $classIds)->get()->groupBy('class_id');
        $missingByStudent = $results->groupBy('student_id')->map(function (Collection $rows) use ($subjectsByClass, $subjectNames): Collection {
            $classId = $rows->first()?->classArm?->class_id;
            $expected = $subjectsByClass->get($classId, collect())->pluck('subject_id');

            return $expected->diff($rows->pluck('subject_id'))->map(fn ($id) => $subjectNames[$id] ?? 'Subject')->values();
        });

        return compact('term', 'results', 'students', 'missingByStudent') + ['pupils' => $results->groupBy('student_id')];
    }

    public function pupil(User $actor, int $studentId): array
    {
        $page = $this->listing($actor);
        $results = $page['pupils']->get($studentId, collect());
        if ($results->isEmpty()) {
            throw new AuthorizationException('No submitted Result rows for this pupil are in your scope.');
        }
        $results->load(['items.component', 'subject']);
        $student = $page['students']->get($studentId);

        return $page + compact('results', 'student');
    }

    public function approve(User $actor, array $studentIds): int
    {
        $page = $this->listing($actor);
        $selected = $page['results']->whereIn('student_id', array_map('intval', $studentIds));
        if ($selected->isEmpty()) {
            throw ValidationException::withMessages(['students' => 'Choose at least one submitted pupil.']);
        }
        foreach ($selected as $result) {
            app(ResultWorkflow::class)->approve($result, $actor);
        }

        return $selected->count();
    }

    public function reject(User $actor, int $studentId, string $reason): int
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Name what the Class manager must fix.']);
        }
        $page = $this->pupil($actor, $studentId);
        foreach ($page['results'] as $result) {
            app(ResultWorkflow::class)->reject($result, $actor, $reason);
        }

        return $page['results']->count();
    }
}
