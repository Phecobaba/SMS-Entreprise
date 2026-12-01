<?php

namespace App\Modules\Core\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Services\AcademicCalendar;
use App\Modules\Academics\Services\FormTeacherAssignments;
use App\Modules\Academics\Services\LearnerTerminology;
use App\Modules\Academics\Services\ResultTeachingAssignments;
use App\Modules\Academics\Services\TeacherFacingLabel;
use App\Modules\Admissions\Models\Student;
use App\Modules\Admissions\Services\AdmissionPipeline;
use App\Modules\Admissions\Services\StudentDirectory;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Core\Models\User;
use App\Modules\Payments\Services\PaymentLedger;
use App\Modules\Portals\Services\PortalOverview;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Services\ResultWorkflow;

class DashboardOverview
{
    public function staffKind(User $actor): ?string
    {
        if ($actor->can('view_all_sections')) {
            return 'admin';
        }
        if ($actor->can('approve_results') || $actor->can('view_attendance_alerts') || $actor->can('manage_promotions')) {
            return 'head';
        }
        if (app(AppNavigation::class)->staffGroups($actor) === ['teaching']) {
            return 'teacher';
        }
        if ($actor->can('manage_payments')) {
            return 'bursar';
        }

        return null;
    }

    public function for(
        User $actor,
        ?int $studentId = null,
        ?array $portalContext = null,
        ?int $sectionId = null,
        ?Section $section = null,
        ?Section $headSection = null,
    ): array {
        $kind = $this->staffKind($actor);
        $groups = app(AppNavigation::class)->staffGroups($actor);
        if (count($groups) > 1) {
            $blocks = [];
            foreach ($groups as $group) {
                $blocks[$group] = match ($group) {
                    'teaching' => $this->teaching($actor),
                    'head' => $this->leadership($actor, 'head', $headSection?->id, $headSection),
                    'admin' => $this->leadership($actor, 'admin', $sectionId, $section),
                };
            }

            $defaultBlock = isset($blocks['teaching']) && $blocks['teaching']['assigned_pairs']->isNotEmpty()
                ? 'teaching'
                : (isset($blocks['head']) ? 'head' : 'admin');

            return ['kind' => 'staff_composed', 'blocks' => $blocks, 'default_block' => $defaultBlock];
        }
        if ($kind === 'head' && ! $section) {
            return ['kind' => 'head_locked'];
        }
        if ($kind === 'admin' || $kind === 'head') {
            return $this->leadership($actor, $kind, $sectionId, $section);
        }

        if ($kind === 'teacher') {
            return $this->teaching($actor);
        }

        if ($kind === 'bursar') {
            return ['kind' => 'bursar', ...app(PaymentLedger::class)->dashboardSummary()];
        }

        $portal = app(PortalOverview::class)->for($actor, $studentId, $portalContext);
        if ($portal !== null) {
            return $portal;
        }

        return ['kind' => 'general'];
    }

    private function leadership(User $actor, string $kind, ?int $sectionId, ?Section $section): array
    {
        $attendance = app(AttendanceService::class)->dashboardSummary($actor, $sectionId);

        return [
            'kind' => $kind,
            'section' => $section,
            'learners_term' => $kind === 'head' ? app(LearnerTerminology::class)->word($section, true) : 'Students',
            'students' => app(StudentDirectory::class)->count($actor, $sectionId),
            'teachers' => app(ResultTeachingAssignments::class)->dashboardTeacherCount($actor, $sectionId),
            'attendance' => $attendance,
            'outstanding_kobo' => app(PaymentLedger::class)->outstandingKobo($actor, $sectionId),
            'approvals' => app(ResultWorkflow::class)->dashboardApprovals($actor, 5, $sectionId),
            'approval_count' => app(ResultWorkflow::class)->dashboardApprovalCount($actor, $sectionId),
            'offers_count' => app(AdmissionPipeline::class)->dashboardPendingOffers($actor, $sectionId),
        ];
    }

    private function teaching(User $actor): array
    {
        $arms = app(FormTeacherAssignments::class)->dashboardArms($actor);
        $arm = $arms->first();
        $assignments = app(ResultTeachingAssignments::class)->assignedPairs($actor);
        $assignedPairs = $assignments->map(fn ($assignment): string => app(TeacherFacingLabel::class)->pair(
            $assignment->subject?->name,
            $assignment->schoolClass?->name,
        ));
        $learnerScope = $arms->map->schoolClass->merge($assignments->pluck('schoolClass'))->filter();
        $session = now('Africa/Lagos')->hour < 12 ? 'Morning' : 'Afternoon';
        $roster = $arm ? app(AttendanceService::class)->dashboardRoster($arm->id, $session) : [];
        $metrics = $this->teacherMetrics($arms, $assignments);
        $attendance = $arm ? app(AttendanceService::class)->dashboardToday($arm->id) : null;

        return [
            'kind' => 'teacher',
            'context' => null,
            'form_arms' => $arms->map(fn ($item): string => app(TeacherFacingLabel::class)->arm($item->schoolClass?->name, $item->name))->values(),
            'assigned_pairs' => $assignedPairs,
            'learner_term' => app(LearnerTerminology::class)->word($learnerScope),
            'learners_term' => app(LearnerTerminology::class)->word($learnerScope, true),
            'students' => $metrics['students'],
            'attendance' => $attendance,
            'attendance_marked' => $attendance !== null && ($attendance[$session] ?? null) !== null,
            ...$metrics,
            'roster' => $roster,
        ];
    }

    private function teacherMetrics($arms, $assignments): array
    {
        $isManager = $arms->isNotEmpty();
        $classIds = ($isManager ? $arms->pluck('class_id') : $assignments->pluck('class_id'))->unique()->values();
        $classArms = ClassArm::whereIn('class_id', $classIds)->get(['id', 'class_id']);
        $armIds = $classArms->pluck('id');
        if ($isManager) {
            $armIds = $arms->pluck('id');
        }
        $students = Student::active()->whereIn('class_arm_id', $armIds)->with('classArm:id,class_id')->get(['id', 'class_arm_id']);
        $term = app(AcademicCalendar::class)->currentTerm();
        $subjectIds = $isManager
            ? $arms->flatMap(fn ($managedArm) => $managedArm->schoolClass?->classSubjects?->pluck('subject_id') ?? collect())->unique()
            : $assignments->pluck('subject_id')->unique();
        $results = $term
            ? Result::where('term_id', $term->id)->whereIn('class_arm_id', $armIds)->whereIn('subject_id', $subjectIds)
                ->select(['id', 'student_id', 'class_arm_id', 'subject_id', 'status'])->withCount('items')->get()
            : collect();

        if (! $isManager) {
            $finish = 0;
            $returned = 0;
            $approved = 0;
            foreach ($assignments as $assignment) {
                $pairStudents = $students->whereIn('class_arm_id', $classArms->where('class_id', $assignment->class_id)->pluck('id'));
                $pairResults = $results->where('subject_id', $assignment->subject_id)->whereIn('student_id', $pairStudents->pluck('id'))->keyBy('student_id');
                $needsWork = $pairStudents->isEmpty() || $pairStudents->contains(function ($student) use ($pairResults): bool {
                    $result = $pairResults->get($student->id);

                    return ! $result || $result->items_count === 0 || in_array($result->status, ['Draft', 'Rejected'], true);
                });
                $hasReturned = $pairResults->contains(fn ($result): bool => $result->status === 'Rejected');
                $isApproved = $pairStudents->isNotEmpty() && $pairStudents->every(function ($student) use ($pairResults): bool {
                    $result = $pairResults->get($student->id);

                    return $result && $result->items_count > 0 && $result->status === 'Approved';
                });
                $finish += $needsWork ? 1 : 0;
                $returned += $hasReturned ? 1 : 0;
                $approved += $isApproved ? 1 : 0;
            }

            return ['is_class_manager' => false, 'students' => $students->count(), 'to_finish' => $finish, 'returned_pairs' => $returned, 'approved_pairs' => $approved, 'total_pairs' => $assignments->count()];
        }

        $mode = $arms->first()?->schoolClass?->level?->section?->result_entry_mode ?? 'subject_teachers';
        $unfinishedSubjects = 0;
        $unfinishedPupils = 0;
        foreach ($arms as $managedArm) {
            $armStudents = $students->where('class_arm_id', $managedArm->id);
            $subjects = $managedArm->schoolClass?->classSubjects?->pluck('subject_id') ?? collect();
            foreach ($subjects as $subjectId) {
                $pairResults = $results->where('class_arm_id', $managedArm->id)->where('subject_id', $subjectId)->keyBy('student_id');
                if ($armStudents->isEmpty() || $armStudents->contains(fn ($student): bool => ! in_array($pairResults->get($student->id)?->status, ['Submitted', 'Approved'], true))) {
                    $unfinishedSubjects++;
                }
            }
            $unfinishedPupils += $armStudents->filter(function ($student) use ($subjects, $results, $managedArm): bool {
                return $subjects->contains(fn ($subjectId): bool => ! in_array(
                    $results->first(fn ($result): bool => $result->class_arm_id === $managedArm->id && $result->subject_id === $subjectId && $result->student_id === $student->id)?->status,
                    ['Submitted', 'Approved'], true,
                ));
            })->count();
        }

        return ['is_class_manager' => true, 'students' => $students->count(), 'to_finish' => $mode === 'class_managers' ? $unfinishedPupils : $unfinishedSubjects, 'finish_unit' => $mode === 'class_managers' ? 'pupils' : 'subjects', 'returned_pairs' => 0, 'approved_pairs' => 0, 'total_pairs' => $assignments->count()];
    }
}
