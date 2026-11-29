<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use App\Modules\Academics\Models\Section;
use App\Modules\Academics\Services\AcademicCalendar;
use App\Modules\Academics\Services\SectionAccess;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditRecorder;
use App\Modules\Results\Models\Result;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ResultEntryMode
{
    public const SUBJECT_TEACHERS = 'subject_teachers';

    public const CLASS_MANAGERS = 'class_managers';

    public function forSection(?Section $section): string
    {
        return $section?->result_entry_mode === self::CLASS_MANAGERS
            ? self::CLASS_MANAGERS
            : self::SUBJECT_TEACHERS;
    }

    public function forClass(int $classId): string
    {
        $section = SchoolClass::with('level.section')->findOrFail($classId)->level?->section;

        return $this->forSection($section);
    }

    public function forArm(int $armId): string
    {
        return $this->forSection(app(SectionAccess::class)->sectionForArm($armId));
    }

    public function currentTermResultCount(Section $section): int
    {
        $term = app(AcademicCalendar::class)->currentTerm();
        if (! $term) {
            return 0;
        }

        return Result::where('term_id', $term->id)
            ->whereIn('class_arm_id', ClassArm::whereHas(
                'schoolClass.level',
                fn ($query) => $query->where('section_id', $section->id),
            )->select('id'))
            ->count();
    }

    public function update(Section $section, string $mode, User $actor): Section
    {
        app(SectionAccess::class)->assertSection($actor, $section->id);
        if (! $actor->can('manage_result_configuration')) {
            throw new AuthorizationException('You cannot change Result entry for this Section.');
        }
        if (! in_array($mode, [self::SUBJECT_TEACHERS, self::CLASS_MANAGERS], true)) {
            throw ValidationException::withMessages(['result_entry_mode' => 'Choose Class managers or Subject teachers.']);
        }
        $count = $this->currentTermResultCount($section);
        if ($count > 0) {
            throw ValidationException::withMessages([
                'result_entry_mode' => "This is locked because {$count} current-term results exist in this Section.",
            ]);
        }

        $before = $this->forSection($section);
        $section->update(['result_entry_mode' => $mode]);
        app(AuditRecorder::class)->record($actor, 'result_entry_mode_changed', $section, [
            'from' => $before,
            'to' => $mode,
        ], 'Results', 'Changed who enters Results for the Section.');

        return $section->refresh();
    }
}
