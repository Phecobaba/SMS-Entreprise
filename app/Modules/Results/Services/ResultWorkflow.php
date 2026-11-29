<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\Subject;
use App\Modules\Academics\Services\ResultAcademicCatalog;
use App\Modules\Academics\Services\ResultTeachingAssignments;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Admissions\Services\StudentDirectory;
use App\Modules\CBT\Models\Exam;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Notifications\Services\InAppNotifications;
use App\Modules\Results\Models\AssessmentComponent;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Models\ResultAuditLog;
use App\Modules\Results\Models\ResultItem;
use App\Modules\Results\Models\ResultTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResultWorkflow
{
    public function dashboardApprovals(User $actor, int $limit = 5, ?int $sectionId = null): array
    {
        $query = Result::where('status', 'Submitted');
        $results = app(SectionAccess::class)->scopeResults($query, $actor, $sectionId)->latest('updated_at')->limit($limit)->get();
        $arms = ClassArm::with('schoolClass.level.section')->whereIn('id', $results->pluck('class_arm_id'))->get()->keyBy('id');
        $subjects = Subject::whereIn('id', $results->pluck('subject_id'))->pluck('name', 'id');
        $teachers = User::whereIn('id', $results->pluck('submitted_by')->filter())->pluck('name', 'id');

        return $results->map(fn ($result) => [
            'url' => route('results.show', $result),
            'class' => trim(($arms->get($result->class_arm_id)?->schoolClass?->name ?? 'Class').' '.($arms->get($result->class_arm_id)?->name ?? '')),
            'subject' => $subjects[$result->subject_id] ?? 'Subject #'.$result->subject_id,
            'teacher' => $teachers[$result->submitted_by] ?? 'Unassigned',
            'status' => $result->status,
            'section' => $arms->get($result->class_arm_id)?->schoolClass?->level?->section?->name,
            'submitted_at' => $result->updated_at,
        ])->all();
    }

    public function dashboardApprovalCount(User $actor, ?int $sectionId = null): int
    {
        return app(SectionAccess::class)->scopeResults(
            Result::where('status', 'Submitted'),
            $actor,
            $sectionId,
        )->count();
    }

    public function dashboardTeacherPending(User $actor): int
    {
        return Result::where('submitted_by', $actor->id)->where('status', 'Submitted')->count();
    }

    public function recordComponentScore(int $studentId, int $subjectId, int $termId, int $componentId, float $score, User $actor): Result
    {
        Gate::forUser($actor)->authorize('manage_cbt');
        $component = AssessmentComponent::findOrFail($componentId);
        if ($score < 0 || $score > (float) $component->max_score) {
            throw ValidationException::withMessages(['score' => 'Converted CBT score is outside this component’s maximum.']);
        }

        return $this->persistDraft($studentId, $subjectId, $termId, [$componentId => $score], $actor, true);
    }

    public function templateForStudent(int $studentId): ?ResultTemplate
    {
        $armId = app(StudentDirectory::class)->classArmId($studentId);

        return app(ResultTemplateResolver::class)->forClassArm($armId);
    }

    public function saveDraft(int $studentId, int $subjectId, int $termId, array $scores, User $actor): Result
    {
        Gate::forUser($actor)->authorize('enter_results');

        return $this->persistDraft($studentId, $subjectId, $termId, $scores, $actor, false, false);
    }

    public function saveClassManagerDraft(int $studentId, int $subjectId, int $termId, array $scores, User $actor): Result
    {
        return $this->persistDraft($studentId, $subjectId, $termId, $scores, $actor, false, true);
    }

    private function persistDraft(int $studentId, int $subjectId, int $termId, array $scores, User $actor, bool $systemAction, bool $classManagerAction = false): Result
    {

        return DB::transaction(function () use ($studentId, $subjectId, $termId, $scores, $actor, $systemAction, $classManagerAction): Result {
            $result = Result::where('student_id', $studentId)->where('subject_id', $subjectId)->where('term_id', $termId)->lockForUpdate()->first();
            if ($result && in_array($result->status, ['Submitted', 'Approved'], true)) {
                throw ValidationException::withMessages(['result' => 'A submitted or approved result cannot be edited. Ask an approver to reject a submitted result first.']);
            }

            $armId = $result?->class_arm_id ?? app(StudentDirectory::class)->classArmId($studentId);
            if ($systemAction) {
                app(SectionAccess::class)->assertClassArm($actor, $armId);
            }
            $academic = app(ResultAcademicCatalog::class)->resultContext($armId, $subjectId, $termId);
            if ($classManagerAction) {
                $this->assertClassManager($actor, $armId);
                if (app(ResultEntryMode::class)->forArm($armId) !== ResultEntryMode::CLASS_MANAGERS) {
                    throw new AuthorizationException('This Section uses Subject teachers for Result entry.');
                }
            } elseif (! $systemAction) {
                if (app(ResultEntryMode::class)->forArm($armId) !== ResultEntryMode::SUBJECT_TEACHERS) {
                    throw new AuthorizationException('This Section uses Class managers for Result entry.');
                }
                app(ResultTeachingAssignments::class)->assertMayEnter($actor, $academic['class_id'], $subjectId);
            }
            $template = $result
                ? app(ResultTemplateResolver::class)->storedFor($result)
                : app(ResultTemplateResolver::class)->forClassArm($armId);
            if (! $template) {
                throw ValidationException::withMessages(['result_template' => $this->missingTemplateMessage($armId)]);
            }
            app(ResultPercentage::class)->assertStoredTemplateTotal($template);
            $maxima = $this->maxima($template);
            if (($scores === [] || collect($scores)->every(fn ($score) => $score === null || $score === '')) && ! $result) {
                throw ValidationException::withMessages(['scores' => 'Enter at least one component score.']);
            }

            foreach ($scores as $componentId => $score) {
                $id = (int) $componentId;
                if (! isset($maxima[$id])) {
                    throw ValidationException::withMessages(["scores.{$id}" => 'That component does not belong to this Result template.']);
                }
                if ($score === null || $score === '') {
                    continue;
                }
                if (! is_numeric($score) || (float) $score < 0 || (float) $score > $maxima[$id] || fmod((float) $score * 2, 1.0) !== 0.0) {
                    throw ValidationException::withMessages(["scores.{$id}" => 'Enter a whole or half mark between zero and the component maximum.']);
                }
                if (! $systemAction && $this->isCbtFedComponent($academic['class_id'], $subjectId, $termId, $id)) {
                    throw ValidationException::withMessages(["scores.{$id}" => 'This score comes from CBT and cannot be changed here.']);
                }
            }

            $new = $result === null;
            if ($new) {
                $result = Result::create(['student_id' => $studentId, 'class_arm_id' => $armId, 'subject_id' => $subjectId, 'term_id' => $termId, 'result_template_id' => $template->id, 'status' => 'Draft']);
            } elseif ($result->status === 'Rejected') {
                $result->update(['status' => 'Draft', 'rejection_reason' => null]);
            }

            foreach ($scores as $componentId => $score) {
                $item = ['result_id' => $result->id, 'assessment_component_id' => (int) $componentId];
                if ($score === null || $score === '') {
                    ResultItem::where($item)->delete();
                } else {
                    ResultItem::updateOrCreate($item, ['score' => round((float) $score, 2)]);
                }
            }
            $total = (float) ResultItem::where('result_id', $result->id)->sum('score');
            $subjectTotal = (float) ($template->section?->result_subject_total ?? 0);
            if ($subjectTotal > 0 && $total > $subjectTotal) {
                throw ValidationException::withMessages(['scores' => 'The total is above this Section\'s Subject total.']);
            }
            $result->update(['total_score' => $total, 'percentage' => app(ResultPercentage::class)->forTemplate($template, $total), 'grade' => null, 'remark' => null]);
            $this->audit($result, $new ? 'Upload' : 'Edit', $actor, 'Draft scores saved');

            return $result;
        });
    }

    public function submit(Result $result, User $actor): Result
    {
        Gate::forUser($actor)->authorize('enter_results');

        return $this->submitResult($result, $actor, false, false);
    }

    public function submitSubjectGrid(Result $result, User $actor): Result
    {
        Gate::forUser($actor)->authorize('enter_results');

        return $this->submitResult($result, $actor, false, true);
    }

    public function submitAsClassManager(Result $result, User $actor): Result
    {
        return $this->submitResult($result, $actor, true, true);
    }

    private function submitResult(Result $result, User $actor, bool $classManagerAction, bool $allowIncomplete): Result
    {

        return DB::transaction(function () use ($result, $actor, $classManagerAction, $allowIncomplete): Result {
            $result = $this->locked($result);
            $academic = app(ResultAcademicCatalog::class)->placement($result->class_arm_id);
            if ($classManagerAction) {
                $this->assertClassManager($actor, $result->class_arm_id);
                abort_unless(app(ResultEntryMode::class)->forArm($result->class_arm_id) === ResultEntryMode::CLASS_MANAGERS, 403);
            } else {
                abort_unless(app(ResultEntryMode::class)->forArm($result->class_arm_id) === ResultEntryMode::SUBJECT_TEACHERS, 403);
                app(ResultTeachingAssignments::class)->assertMayEnter($actor, $academic['class_id'], $result->subject_id);
            }
            if ($result->status !== 'Draft' && $result->status !== 'Rejected') {
                throw ValidationException::withMessages(['result' => 'Only a draft or rejected result can be submitted.']);
            }
            $template = app(ResultTemplateResolver::class)->storedFor($result);
            app(GradeScale::class)->assertComplete($template->grading_scheme_id);
            app(ResultPercentage::class)->assertStoredTemplateTotal($template);
            $maxima = $this->maxima($template);
            $items = ResultItem::where('result_id', $result->id)->get();
            if ($items->isEmpty() || $items->pluck('assessment_component_id')->diff(array_keys($maxima))->isNotEmpty()) {
                throw ValidationException::withMessages(['scores' => 'Enter at least one valid component score before submitting.']);
            }
            if (! $allowIncomplete && $items->count() !== count($maxima)) {
                throw ValidationException::withMessages(['scores' => 'Enter every component score before submitting.']);
            }
            $total = (float) $items->sum('score');
            $percentage = app(ResultPercentage::class)->forTemplate($template, $total);
            $band = app(GradeScale::class)->bandFor($template->grading_scheme_id, $percentage);
            if (! $band) {
                throw ValidationException::withMessages(['grade' => 'The grading scheme has no band for this score. Complete the grade bands first.']);
            }

            $result->update(['status' => 'Submitted', 'submitted_by' => $actor->id, 'rejection_reason' => null, 'total_score' => $total, 'percentage' => $percentage, 'grade' => $band->grade, 'remark' => $band->remark]);
            $this->audit($result, 'Submit', $actor, 'Submitted for approval');

            return $result;
        });
    }

    private function assertClassManager(User $actor, int $armId): void
    {
        if (! ClassArm::whereKey($armId)->where('form_teacher_user_id', $actor->id)->exists()) {
            throw new AuthorizationException('Only this arm\'s Class manager may enter its Results.');
        }
    }

    private function isCbtFedComponent(int $classId, int $subjectId, int $termId, int $componentId): bool
    {
        return Exam::where('class_id', $classId)->where('subject_id', $subjectId)
            ->where('term_id', $termId)->where('assessment_component_id', $componentId)
            ->whereHas('type', fn ($query) => $query->where('feeds_results', true))->exists();
    }

    public function saveAndSubmit(int $studentId, int $subjectId, int $termId, array $scores, User $actor): Result
    {
        return DB::transaction(function () use ($studentId, $subjectId, $termId, $scores, $actor): Result {
            $result = $this->saveDraft($studentId, $subjectId, $termId, $scores, $actor);

            return $this->submit($result, $actor);
        });
    }

    public function approve(Result $result, User $actor): Result
    {
        Gate::forUser($actor)->authorize('approve_results');
        app(SectionAccess::class)->assertClassArm($actor, $result->class_arm_id);

        return DB::transaction(function () use ($result, $actor): Result {
            $result = $this->locked($result);
            if ($result->status !== 'Submitted') {
                throw ValidationException::withMessages(['result' => 'Only a submitted result can be approved.']);
            }
            $ownSubmission = (int) $result->submitted_by === (int) $actor->id;
            if ($ownSubmission && ! $actor->can('view_all_sections')) {
                throw ValidationException::withMessages(['result' => 'You submitted this result. Another Head or an Admin must approve it.']);
            }
            $result->update(['status' => 'Approved', 'approved_by' => $actor->id, 'locked_at' => now()]);
            $this->audit($result, 'Approve', $actor, 'Approved and locked');
            app(AuditRecorder::class)->record($actor, 'result_approved', $result, ['status' => 'Approved', 'own_submission' => $ownSubmission], 'Results', 'Result approved and locked.');
            app(ResultCards::class)->compile($result);
            app(InAppNotifications::class)->sendForStudent(
                $result->student_id,
                app(StudentDirectory::class)->userIds([$result->student_id])[0],
                app(StudentDirectory::class)->names([$result->student_id])[$result->student_id],
                'Result updated',
                'An approved subject result is now available on your portal, subject to the school payment rule.',
            );

            return $result;
        });
    }

    public function reject(Result $result, User $actor, string $reason): Result
    {
        Gate::forUser($actor)->authorize('approve_results');
        app(SectionAccess::class)->assertClassArm($actor, $result->class_arm_id);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Explain why this result is being rejected.']);
        }

        return DB::transaction(function () use ($result, $actor, $reason): Result {
            $result = $this->locked($result);
            if ($result->status !== 'Submitted') {
                throw ValidationException::withMessages(['result' => 'Only a submitted result can be rejected.']);
            }
            if ((int) $result->submitted_by === (int) $actor->id && ! $actor->can('view_all_sections')) {
                throw ValidationException::withMessages(['result' => 'You submitted this result. Another Head or an Admin must reject it.']);
            }
            $result->update(['status' => 'Rejected', 'approved_by' => null, 'rejection_reason' => trim($reason)]);
            $this->audit($result, 'Reject', $actor, trim($reason));
            app(AuditRecorder::class)->record($actor, 'result_rejected', $result, ['reason' => trim($reason), 'status' => 'Rejected'], 'Results', 'Result returned to the assigned teacher for correction.');
            $classManagerMode = app(ResultEntryMode::class)->forArm($result->class_arm_id) === ResultEntryMode::CLASS_MANAGERS;
            $recipientId = $classManagerMode
                ? ClassArm::whereKey($result->class_arm_id)->value('form_teacher_user_id')
                : $result->submitted_by;
            if ($recipientId) {
                app(InAppNotifications::class)->send(
                    [(int) $recipientId],
                    'Result returned for correction',
                    trim($reason),
                    $classManagerMode
                        ? route('results.teacher.class', $result->class_arm_id, false)
                        : route('results.index', ['status' => 'Rejected'], false),
                );
            }

            return $result;
        });
    }

    private function locked(Result $result): Result
    {
        return Result::whereKey($result->id)->lockForUpdate()->firstOrFail();
    }

    public function missingTemplateMessage(int $classArmId): string
    {
        $arm = ClassArm::with('schoolClass')->findOrFail($classArmId);
        $class = $arm->schoolClass?->name ?? 'this class';

        return "No result template applies to {$class}. Ask your head or the school office to set one up.";
    }

    private function maxima(ResultTemplate $template): array
    {
        $maxima = [];
        foreach ($template->components as $entry) {
            $maxima[$entry->assessment_component_id] = (float) $entry->component->max_score;
        }
        if ($maxima === [] || array_sum($maxima) <= 0) {
            throw ValidationException::withMessages(['result_template' => 'The result template needs at least one valid component.']);
        }

        return $maxima;
    }

    private function audit(Result $result, string $action, User $actor, string $note): void
    {
        ResultAuditLog::create(['result_id' => $result->id, 'action' => $action, 'user_id' => $actor->id, 'note' => $note, 'created_at' => now()]);
    }
}
