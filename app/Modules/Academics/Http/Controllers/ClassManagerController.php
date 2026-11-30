<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Services\FormTeacherAssignments;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Academics\Services\SectionTeacherDirectory;
use App\Modules\Admissions\Services\StudentDirectory;
use App\Modules\Results\Services\ClassManagerResultSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClassManagerController extends Controller
{
    public function index(
        Request $request,
        SectionAccess $access,
        SectionTeacherDirectory $teachers,
        StudentDirectory $students,
        ClassManagerResultSummary $results,
    ): View {
        Gate::authorize('manage_attendance');
        $filters = $request->validate([
            'section' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'missing' => ['nullable', 'boolean'],
        ]);
        $sectionId = isset($filters['section']) ? (int) $filters['section'] : null;
        if ($sectionId) {
            $access->assertSection($request->user(), $sectionId);
        }
        $search = trim((string) ($filters['search'] ?? ''));

        $base = ClassArm::query()->with(['schoolClass.level.section', 'formTeacher']);
        $access->scopeArms($base, $request->user(), $sectionId);
        $base->when($search !== '', function (Builder $query) use ($search): void {
            $query->where(function (Builder $matching) use ($search): void {
                $matching->whereHas('schoolClass', fn (Builder $class) => $class->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('formTeacher', fn (Builder $teacher) => $teacher->where('name', 'like', '%'.$search.'%'))
                    ->orWhere(function (Builder $arm) use ($search): void {
                        $arm->where('is_whole_class', false)->where('name', 'like', '%'.$search.'%');
                    });
            });
        });

        $noManagerCount = (clone $base)->whereNull('form_teacher_user_id')->count();
        $arms = $base
            ->when($request->boolean('missing'), fn (Builder $query) => $query->whereNull('form_teacher_user_id'))
            ->orderBy(SchoolClass::select('name')->whereColumn('classes.id', 'class_arms.class_id'))
            ->orderBy('is_whole_class')->orderBy('name')->orderBy('id')
            ->paginate(20)->withQueryString();
        $armIds = $arms->getCollection()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $counts = $students->countsByArmIds($armIds);
        $resultSummaries = $results->forArms($armIds);
        $sectionIds = $arms->getCollection()->map(fn (ClassArm $arm) => $arm->schoolClass?->level?->section_id)
            ->filter()->map(fn ($id): int => (int) $id)->unique();
        $candidateGroups = $sectionIds->mapWithKeys(fn (int $id): array => [
            $id => $teachers->candidates($id, SectionTeacherDirectory::FORM_PERMISSION, $request->user()->can('view_all_sections')),
        ]);
        $sections = Section::whereIn('id', $access->sectionIds($request->user()))->orderBy('name')->limit(100)->get();

        return view('academics.class-managers', [
            'arms' => $arms,
            'counts' => $counts,
            'resultSummaries' => $resultSummaries,
            'candidateGroups' => $candidateGroups,
            'sections' => $sections,
            'filters' => ['section' => $sectionId, 'search' => $search, 'missing' => $request->boolean('missing')],
            'noManagerCount' => $noManagerCount,
            'canViewAll' => $request->user()->can('view_all_sections'),
            'hasSection' => $request->user()->can('view_all_sections') || $access->sectionIds($request->user()) !== [],
        ]);
    }

    public function store(Request $request, FormTeacherAssignments $assignments): RedirectResponse
    {
        Gate::authorize('manage_attendance');
        $data = $request->validate([
            'class_arm_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'section' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'missing' => ['nullable', 'boolean'],
        ]);
        $assignments->assign((int) $data['class_arm_id'], (int) $data['user_id'], $request->user());

        return redirect()->route('academics.class-managers.index', $this->returnFilters($data))
            ->with('status', 'Class manager saved. The change was logged and the people affected were notified.');
    }

    public function destroy(int $arm, Request $request, FormTeacherAssignments $assignments): RedirectResponse
    {
        Gate::authorize('manage_attendance');
        $data = $request->validate([
            'section' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'missing' => ['nullable', 'boolean'],
        ]);
        $assignments->unassign($arm, $request->user());

        return redirect()->route('academics.class-managers.index', $this->returnFilters($data))
            ->with('status', 'Class manager unassigned. Results stayed on record, and the change was logged.');
    }

    private function returnFilters(array $data): array
    {
        return collect($data)->only(['section', 'search', 'missing'])
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== false)->all();
    }
}
