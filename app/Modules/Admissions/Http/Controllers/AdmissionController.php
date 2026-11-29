<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Admissions\Models\AdmissionChecklistItem;
use App\Modules\Admissions\Models\Candidate;
use App\Modules\Admissions\Services\AdmissionPipeline;
use App\Modules\Admissions\Services\CandidateAccount;
use App\Modules\Admissions\Services\CandidateSlipPdf;
use App\Modules\Core\Models\School;
use App\Modules\Core\Services\PasswordRules;
use App\Modules\Core\TenantContext;
use App\Modules\Payments\Services\PaymentLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdmissionController extends Controller
{
    public function registration(): View
    {
        return view('admissions.register');
    }

    public function register(Request $request, AdmissionPipeline $pipeline, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->where('school_id', $context->id())],
            'phone' => ['required', 'string', 'max:40'],
            'applied_level_id' => ['nullable', 'integer', Rule::exists('academic_levels', 'id')->where('school_id', $context->id())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        app(PasswordRules::class)->validate($data['password'], null, School::findOrFail($context->id())->name);
        $candidate = $pipeline->register($data);
        Auth::loginUsingId($candidate->user_id);
        $request->session()->regenerate();

        return redirect()->route('admissions.mine')->with('status', 'Registration received. Payment confirmation is pending.');
    }

    public function mine(PaymentLedger $payments): View
    {
        $candidate = Candidate::with(['history', 'checklist.item', 'offer'])->where('user_id', Auth::id())->firstOrFail();

        return view('admissions.mine', ['candidate' => $candidate, 'invoices' => $payments->candidateInvoices($candidate->id)]);
    }

    public function respondOwn(Request $request, AdmissionPipeline $pipeline): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', Rule::in(['Accepted', 'Declined'])]]);
        $candidate = Candidate::where('user_id', Auth::id())->firstOrFail();
        $pipeline->respond($candidate, $data['response'], $request->user());

        return redirect()->route('admissions.mine')->with('status', 'Your response was recorded.');
    }

    public function index(Request $request, SectionAccess $sections): View
    {
        $candidates = $sections->scopeCandidates(Candidate::with([
            'offer', 'appliedLevel.section', 'application.appliedClass.level.section', 'application.examSession',
            'examSubmissions' => fn ($query) => $query->where('status', 'Submitted')->latest('submitted_at'),
        ]), $request->user());

        return view('admissions.index', [
            'candidates' => $candidates->latest()->paginate(20),
            'items' => AdmissionChecklistItem::orderBy('label')->paginate(20, ['*'], 'items_page'),
        ]);
    }

    public function show(int $candidate, Request $request, SectionAccess $sections): View
    {
        $sections->assertCandidate($request->user(), $candidate);
        $record = Candidate::with(['history', 'checklist.item', 'offer', 'student', 'appliedLevel.section', 'application.appliedClass.level.section'])->findOrFail($candidate);
        $appliedClassId = $record->application?->class_id;
        $sectionId = $record->application?->appliedClass?->level?->section_id ?? $record->appliedLevel?->section_id;
        $classes = SchoolClass::with(['level', 'arms'])->when(
            $appliedClassId,
            fn ($query) => $query->whereKey($appliedClassId),
            fn ($query) => $query->whereHas('level', fn ($level) => $level->where('section_id', $sectionId)),
        )->orderBy('id')->get();

        return view('admissions.show', [
            'candidate' => $record,
            'classes' => $classes,
            'arms' => $classes->flatMap->arms,
        ]);
    }

    public function examTaken(int $candidate, AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $pipeline->recordExamTaken(Candidate::findOrFail($candidate), $request->user());

        return redirect()->route('admissions.show', $candidate)->with('status', 'Exam attendance recorded.');
    }

    public function examOutcome(int $candidate, AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $data = $request->validate(['outcome' => ['required', Rule::in(['Passed', 'Failed'])]]);
        $pipeline->recordExamOutcome(Candidate::findOrFail($candidate), $request->user(), $data['outcome']);

        return redirect()->route('admissions.show', $candidate)->with('status', 'Manual exam outcome recorded.');
    }

    public function addChecklistItem(AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:255', Rule::unique('admission_checklist_items')->where('school_id', app(TenantContext::class)->id())]]);
        $pipeline->addChecklistItem($data['label']);

        return redirect()->route('admissions.index')->with('status', 'Checklist item added to active candidates.');
    }

    public function checklist(int $candidate, int $item, AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $data = $request->validate(['is_complete' => ['required', 'boolean']]);
        $pipeline->setChecklist(Candidate::findOrFail($candidate), AdmissionChecklistItem::findOrFail($item), $request->user(), (bool) $data['is_complete']);

        return redirect()->route('admissions.show', $candidate)->with('status', 'Checklist updated.');
    }

    public function offer(int $candidate, AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $data = $request->validate(['response_deadline' => ['required', 'date', 'after_or_equal:today']]);
        $pipeline->extendOffer(Candidate::findOrFail($candidate), $request->user(), $data['response_deadline']);

        return redirect()->route('admissions.show', $candidate)->with('status', 'Offer extended.');
    }

    public function lapse(int $candidate, AdmissionPipeline $pipeline, Request $request): RedirectResponse
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $pipeline->lapse(Candidate::findOrFail($candidate));

        return redirect()->route('admissions.show', $candidate)->with('status', 'Expired offer marked lapsed.');
    }

    public function convert(int $candidate, AdmissionPipeline $pipeline, Request $request): RedirectResponse|Response
    {
        app(SectionAccess::class)->assertCandidate($request->user(), $candidate);
        $data = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'class_arm_id' => ['nullable', 'integer'],
            'override' => ['sometimes', 'boolean'],
            'override_reason' => ['nullable', 'required_if:override,1', 'string', 'min:10', 'max:500'],
        ]);
        $classId = isset($data['class_id'])
            ? (int) $data['class_id']
            : ClassArm::findOrFail((int) $data['class_arm_id'])->class_id;
        $pipeline->convert(
            Candidate::findOrFail($candidate), $request->user(),
            isset($data['class_arm_id']) ? (int) $data['class_arm_id'] : null,
            (bool) ($data['override'] ?? false), $data['override_reason'] ?? null,
            $classId,
        );
        $credential = $pipeline->takeParentCredential();
        if ($credential) {
            $slip = app(CandidateAccount::class)->parentSlip(
                $credential['user'], $credential['temporary_password'], $credential['children'],
            );
            $pdf = app(CandidateSlipPdf::class)->render([$slip]);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="parent-credentials.pdf"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ]);
        }

        return redirect()->route('admissions.show', $candidate)->with('status', 'Candidate converted to student.');
    }
}
