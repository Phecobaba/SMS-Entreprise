<?php

namespace App\Modules\Results\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Services\FormTeacherAssignments;
use App\Modules\Academics\Services\ResultAcademicCatalog;
use App\Modules\Academics\Services\ResultTeachingAssignments;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Academics\Services\TeacherFacingLabel;
use App\Modules\Admissions\Services\StudentDirectory;
use App\Modules\Core\Services\SchoolExcel;
use App\Modules\Results\Models\Result;
use App\Modules\Results\Models\ResultCard;
use App\Modules\Results\Services\ResultEntryGrid;
use App\Modules\Results\Services\ResultEntryMode;
use App\Modules\Results\Services\ResultExcel;
use App\Modules\Results\Services\ResultPupilReview;
use App\Modules\Results\Services\ResultTemplateResolver;
use App\Modules\Results\Services\ResultWorkflow;
use App\Modules\Results\Services\TeacherResultsWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ResultWorkflowController extends Controller
{
    public function index(StudentDirectory $students, ResultAcademicCatalog $academics, ResultTeachingAssignments $assignments, Request $request): View
    {
        $teacherWorkspace = app(TeacherResultsWorkspace::class);
        if ($teacherWorkspace->isTeacherWorkspace($request->user(), $request)) {
            return view('results.teacher.index', $teacherWorkspace->landing($request->user(), $request));
        }

        $fullView = Gate::allows('manage_result_settings') || Gate::allows('approve_results');
        $query = Result::with(['classArm.schoolClass', 'submittedBy'])
            ->when($fullView, fn ($builder) => $builder->where('status', 'Submitted')->whereHas(
                'classArm.schoolClass.level.section',
                fn ($section) => $section->where('result_entry_mode', ResultEntryMode::SUBJECT_TEACHERS),
            ))
            ->latest();
        $fullCardView = $fullView || Gate::allows('add_principal_comment') || Gate::allows('add_proprietor_comment');
        if ($fullView) {
            app(SectionAccess::class)->scopeResults($query, $request->user());
        } else {
            $scopes = $assignments->resultScopesFor($request->user());
            $query->where(function ($builder) use ($scopes): void {
                foreach ($scopes as $scope) {
                    $builder->orWhere(function ($part) use ($scope): void {
                        $part->where('subject_id', $scope['subject_id'])->whereIn('class_arm_id', $scope['arm_ids']);
                    });
                }
                if ($scopes === []) {
                    $builder->whereRaw('1 = 0');
                }
            });
        }
        $results = $query->paginate(20);
        $cardQuery = ResultCard::latest();
        if ($fullCardView) {
            app(SectionAccess::class)->scopeCards($cardQuery, $request->user());
        } else {
            $cardQuery->whereIn('class_arm_id', app(FormTeacherAssignments::class)->dashboardArms($request->user())->pluck('id'));
        }
        $cards = $cardQuery->paginate(20, ['*'], 'cards_page');

        $labels = $academics->labels($results->pluck('subject_id')->all(), $results->pluck('term_id')->all());
        $pairLabels = $results->mapWithKeys(fn (Result $result): array => [
            $result->id => app(TeacherFacingLabel::class)->pair(
                $labels['subjects'][$result->subject_id] ?? null,
                $result->classArm?->schoolClass?->name,
            ),
        ]);

        return view('results.index', [
            'results' => $results,
            'studentNames' => $students->names($results->pluck('student_id')->all()),
            'labels' => $labels,
            'pairLabels' => $pairLabels,
            'unassignedPairs' => $fullView ? $assignments->unassignedPairOptions($request->user()) : collect(),
            'cards' => $cards,
            'cardNames' => $students->names($cards->pluck('student_id')->all()),
        ]);
    }

    public function newForStudent(int $student, ResultWorkflow $workflow, StudentDirectory $students, ResultAcademicCatalog $academics, ResultTeachingAssignments $assignments, Request $request): View
    {
        abort(403, 'Use the assigned subject and class workspace to enter scores.');
        $armId = $students->classArmId($student);
        if (Gate::allows('manage_result_settings')) {
            app(SectionAccess::class)->assertClassArm($request->user(), $armId);
        }
        $subjects = $assignments->subjectsForArm($request->user(), $armId);
        abort_if($subjects === [], 403, 'You have no assigned subjects for this student.');
        $template = $workflow->templateForStudent($student);
        $names = $students->names([$student]);
        $placement = ClassArm::with('schoolClass')->findOrFail($armId);

        return view('results.new', [
            'studentId' => $student,
            'studentName' => $names[$student] ?? 'Student #'.$student,
            'template' => $template,
            'templateMessage' => $template ? null : $workflow->missingTemplateMessage($armId),
            ...$academics->options(),
            'subjects' => $subjects,
            'subjectLabels' => collect($subjects)->mapWithKeys(fn ($subject): array => [
                $subject->id => app(TeacherFacingLabel::class)->pair($subject->name, $placement->schoolClass?->name),
            ]),
        ]);
    }

    public function store(Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        abort_if(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403, 'Use your assigned subject and class to enter current-term scores.');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'term_id' => ['required', 'integer'],
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $scores = array_filter($data['scores'], fn ($score) => $score !== null && $score !== '');
        $result = $workflow->saveDraft((int) $data['student_id'], (int) $data['subject_id'], (int) $data['term_id'], $scores, $request->user());

        return redirect()->route('results.show', $result)->with('status', 'Draft scores saved.');
    }

    public function teacherPair(int $class, int $subject, Request $request, TeacherResultsWorkspace $workspace): View
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);

        return view('results.teacher.grid', app(ResultEntryGrid::class)->subject($request->user(), $class, $subject));
    }

    public function teacherGridSave(int $class, int $subject, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        $data = $request->validate(['scores' => ['required', 'array']]);
        $count = $grid->saveSubject($request->user(), $class, $subject, $data['scores']);

        return redirect()->route('results.teacher.pair', [$class, $subject])->with('status', $count.' pupil draft'.($count === 1 ? '' : 's').' saved.');
    }

    public function teacherGridSubmit(int $class, int $subject, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        if ($request->has('scores')) {
            $grid->saveSubject($request->user(), $class, $subject, $request->input('scores', []));
        }
        $count = $grid->submitSubject($request->user(), $class, $subject, $request->boolean('confirm_blanks'));

        return redirect()->route('results.teacher.pair', [$class, $subject])->with('status', $count.' pupil result'.($count === 1 ? '' : 's').' submitted.');
    }

    public function teacherExcelTemplate(int $class, int $subject, Request $request, ResultExcel $excel): Response
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);
        abort_unless(app(ResultEntryMode::class)->forClass($class) === ResultEntryMode::SUBJECT_TEACHERS, 403);
        $download = $excel->subjectTemplate($request->user(), $class, $subject);

        return response($download['contents'], 200, [
            'Content-Type' => SchoolExcel::MIME,
            'Content-Disposition' => 'attachment; filename="'.$download['filename'].'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function teacherExcelPreview(int $class, int $subject, Request $request, ResultExcel $excel): View
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);
        abort_unless(app(ResultEntryMode::class)->forClass($class) === ResultEntryMode::SUBJECT_TEACHERS, 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx'],
        ]);
        $page = app(ResultEntryGrid::class)->subject($request->user(), $class, $subject);
        $page['uploadPreview'] = $excel->previewSubject($request->user(), $class, $subject, $data['file']);

        return view('results.teacher.grid', $page);
    }

    public function excelApply(Request $request, ResultExcel $excel): RedirectResponse
    {
        $data = $request->validate(['upload_token' => ['required', 'string', 'size:48']]);
        if ($request->routeIs('results.class-manager.excel.apply')) {
            $report = $excel->apply($request->user(), $data['upload_token'], 'class', (int) $request->route('arm'));
        } else {
            $report = $excel->apply(
                $request->user(),
                $data['upload_token'],
                'subject',
                (int) $request->route('class'),
                (int) $request->route('subject'),
            );
        }

        return redirect()->route('results.index')->with('status', $report['scores_to_save'].' score'.($report['scores_to_save'] === 1 ? '' : 's').' saved as Draft.');
    }

    public function classExcelTemplate(int $arm, Request $request, ResultExcel $excel): Response
    {
        $download = $excel->classTemplate($request->user(), $arm);

        return response($download['contents'], 200, ['Content-Type' => SchoolExcel::MIME,
            'Content-Disposition' => 'attachment; filename="'.$download['filename'].'"', 'Cache-Control' => 'no-store']);
    }

    public function classExcelPreview(int $arm, Request $request, ResultExcel $excel): View
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:xlsx']]);
        $page = app(ResultEntryGrid::class)->overview($request->user(), $arm);
        $page['uploadPreview'] = $excel->previewClass($request->user(), $arm, $data['file']);

        return view('results.teacher.class-overview', $page);
    }

    public function teacherEntry(int $class, int $subject, int $student, Request $request, TeacherResultsWorkspace $workspace): View
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);

        return view('results.teacher.entry', $workspace->entry($request->user(), $class, $subject, $student));
    }

    public function teacherSave(int $class, int $subject, int $student, Request $request, TeacherResultsWorkspace $workspace, ResultWorkflow $workflow): RedirectResponse
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);
        $context = $workspace->entry($request->user(), $class, $subject, $student);
        if (! $context['term']) {
            return redirect()->route('results.teacher.entry', [$class, $subject, $student])
                ->withErrors(['term' => 'Score entry is unavailable because no current term is configured.']);
        }
        $workspace->assertCurrentTerm($context['term']->id);

        $data = $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $scores = array_filter($data['scores'], fn ($score) => $score !== null && $score !== '');
        $workflow->saveDraft($student, $subject, $context['term']->id, $scores, $request->user());

        return redirect()->route('results.teacher.entry', [$class, $subject, $student])->with('status', 'Draft scores saved.');
    }

    public function teacherSubmit(int $class, int $subject, int $student, Request $request, TeacherResultsWorkspace $workspace, ResultWorkflow $workflow): RedirectResponse
    {
        abort_unless(app(ResultTeachingAssignments::class)->hasAssignments($request->user()), 403);
        $context = $workspace->entry($request->user(), $class, $subject, $student);
        if (! $context['term']) {
            return redirect()->route('results.teacher.entry', [$class, $subject, $student])
                ->withErrors(['term' => 'Score entry is unavailable because no current term is configured.']);
        }
        $workspace->assertCurrentTerm($context['term']->id);

        if (! $request->has('scores')) {
            $existing = Result::where('student_id', $student)
                ->where('subject_id', $subject)
                ->where('term_id', $context['term']->id)
                ->firstOrFail();
            $workflow->submit($existing, $request->user());

            return redirect()->route('results.teacher.entry', [$class, $subject, $student])->with('status', 'Result submitted for approval.');
        }

        $data = $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $scores = array_filter($data['scores'], fn ($score) => $score !== null && $score !== '');
        $workflow->saveAndSubmit($student, $subject, $context['term']->id, $scores, $request->user());

        return redirect()->route('results.teacher.entry', [$class, $subject, $student])->with('status', 'Result submitted for approval.');
    }

    public function teacherClass(int $arm, Request $request, TeacherResultsWorkspace $workspace): View
    {
        if (app(ResultEntryMode::class)->forArm($arm) === ResultEntryMode::CLASS_MANAGERS) {
            return view('results.teacher.class-overview', app(ResultEntryGrid::class)->overview($request->user(), $arm));
        }

        return view('results.teacher.class', $workspace->formClass($request->user(), $arm));
    }

    public function classManagerGrid(int $arm, int $subject, Request $request, ResultEntryGrid $grid): View
    {
        return view('results.teacher.grid', $grid->classSubject($request->user(), $arm, $subject) + ['classManagerArmId' => $arm]);
    }

    public function classManagerOpenSubject(int $arm, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'integer']]);
        $grid->classSubject($request->user(), $arm, (int) $data['subject']);

        return redirect()->route('results.class-manager.grid', [$arm, (int) $data['subject']]);
    }

    public function classManagerGridSave(int $arm, int $subject, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        $data = $request->validate(['scores' => ['required', 'array']]);
        $count = $grid->saveClassSubject($request->user(), $arm, $subject, $data['scores']);

        return redirect()->route('results.class-manager.grid', [$arm, $subject])->with('status', $count.' pupil draft'.($count === 1 ? '' : 's').' saved.');
    }

    public function classManagerPupil(int $arm, int $student, Request $request, ResultEntryGrid $grid): View
    {
        return view('results.teacher.pupil', $grid->pupil($request->user(), $arm, $student));
    }

    public function classManagerPupilSubmit(int $arm, int $student, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        $count = $grid->submitPupil($request->user(), $arm, $student, $request->boolean('confirm_blanks'));

        return redirect()->route('results.class-manager.pupil', [$arm, $student])->with('status', $count.' Subject result'.($count === 1 ? '' : 's').' submitted.');
    }

    public function classManagerSubmitComplete(int $arm, Request $request, ResultEntryGrid $grid): RedirectResponse
    {
        $counts = $grid->submitCompletePupils($request->user(), $arm);

        return redirect()->route('results.teacher.class', $arm)
            ->with('status', $counts['submittedPupils'].' complete pupil'.($counts['submittedPupils'] === 1 ? '' : 's').' submitted.');
    }

    public function show(int $result, StudentDirectory $students, ResultAcademicCatalog $academics, ResultTeachingAssignments $assignments, Request $request): View
    {
        $result = Result::with(['items.component', 'audit', 'classArm.schoolClass', 'submittedBy'])->findOrFail($result);
        if (Gate::allows('manage_result_settings') || Gate::allows('approve_results')) {
            app(SectionAccess::class)->assertClassArm($request->user(), $result->class_arm_id);
        } else {
            $placement = $academics->placement($result->class_arm_id);
            abort_unless($assignments->mayEnter($request->user(), $placement['class_id'], $result->subject_id), 403);
        }

        $labels = $academics->labels([$result->subject_id], [$result->term_id]);

        return view('results.show', [
            'result' => $result,
            'template' => app(ResultTemplateResolver::class)->stored($result->result_template_id),
            'studentName' => $students->names([$result->student_id])[$result->student_id] ?? 'Student #'.$result->student_id,
            'labels' => $labels,
            'pairLabel' => app(TeacherFacingLabel::class)->pair(
                $labels['subjects'][$result->subject_id] ?? null,
                $result->classArm?->schoolClass?->name,
            ),
            'canEnterScores' => $assignments->mayEnter($request->user(), $result->classArm->class_id, $result->subject_id),
        ]);
    }

    public function reviewPupils(Request $request, ResultPupilReview $review): View
    {
        return view('results.review-pupils', $review->listing($request->user()));
    }

    public function reviewPupil(int $student, Request $request, ResultPupilReview $review): View
    {
        return view('results.review-pupil', $review->pupil($request->user(), $student));
    }

    public function approvePupils(Request $request, ResultPupilReview $review): RedirectResponse
    {
        $data = $request->validate(['students' => ['required', 'array'], 'students.*' => ['integer']]);
        $count = $review->approve($request->user(), $data['students']);

        return redirect()->route('results.review.pupils')->with('status', $count.' Result row'.($count === 1 ? '' : 's').' approved.');
    }

    public function rejectPupil(int $student, Request $request, ResultPupilReview $review): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:500']]);
        $review->reject($request->user(), $student, $data['rejection_reason']);

        return redirect()->route('results.review.pupils')->with('status', 'Pupil Results returned to the Class manager.');
    }

    public function updateDraft(int $result, Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['scores' => ['required', 'array'], 'scores.*' => ['nullable', 'numeric', 'min:0']]);
        $scores = array_filter($data['scores'], fn ($score) => $score !== null && $score !== '');
        $record = Result::findOrFail($result);
        $workflow->saveDraft($record->student_id, $record->subject_id, $record->term_id, $scores, $request->user());

        return redirect()->route('results.show', $result)->with('status', 'Draft scores saved.');
    }

    public function submit(int $result, Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        $workflow->submit(Result::findOrFail($result), $request->user());

        return redirect()->route('results.show', $result)->with('status', 'Result submitted for approval.');
    }

    public function approve(int $result, Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        $workflow->approve(Result::findOrFail($result), $request->user());

        return redirect()->route('results.show', $result)->with('status', 'Result approved and locked.');
    }

    public function reject(int $result, Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:500']]);
        $workflow->reject(Result::findOrFail($result), $request->user(), $data['rejection_reason']);

        return redirect()->route('results.show', $result)->with('status', 'Result rejected for correction.');
    }
}
