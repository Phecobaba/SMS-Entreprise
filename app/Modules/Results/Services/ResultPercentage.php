<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Models\Section;
use App\Modules\Results\Models\AssessmentComponent;
use App\Modules\Results\Models\ResultTemplate;
use Illuminate\Validation\ValidationException;
use Traversable;

class ResultPercentage
{
    /** @var array<int, float> */
    private array $totals = [];

    public function forTemplate(ResultTemplate $template, float $score): float
    {
        return $this->fromTotal($score, $this->subjectTotal($template));
    }

    public function fromTotal(float $score, float $subjectTotal): float
    {
        if ($subjectTotal <= 0) {
            throw ValidationException::withMessages(['subject_total' => 'Set a Subject total greater than zero.']);
        }

        return round($score / $subjectTotal * 100, 2);
    }

    public function roundedForGrade(float $percentage): int
    {
        return (int) round($percentage, 0, PHP_ROUND_HALF_UP);
    }

    public function average(iterable $percentages): ?float
    {
        $values = collect($percentages instanceof Traversable ? iterator_to_array($percentages) : $percentages)
            ->filter(fn ($value): bool => $value !== null && $value !== '')
            ->map(fn ($value): float => (float) $value);

        return $values->isEmpty() ? null : round((float) $values->avg(), 1, PHP_ROUND_HALF_UP);
    }

    public function displayAverage(?float $average): string
    {
        return $average === null ? '' : number_format($average, 1, '.', '');
    }

    public function subjectTotal(ResultTemplate $template): float
    {
        $sectionId = (int) $template->section_id;

        return $this->totals[$sectionId] ??= (float) Section::whereKey($sectionId)->value('result_subject_total');
    }

    public function componentTotal(array $componentIds): float
    {
        return round((float) AssessmentComponent::whereIn('id', $componentIds)->sum('max_score'), 2);
    }

    public function assertTemplateTotal(int $sectionId, array $componentIds): void
    {
        $subjectTotal = (float) Section::whereKey($sectionId)->value('result_subject_total');
        $componentTotal = $this->componentTotal($componentIds);
        if (abs($componentTotal - $subjectTotal) > 0.001) {
            throw ValidationException::withMessages([
                'components' => 'Components add up to '.$this->display($componentTotal).'. They must add up to the Subject total, '.$this->display($subjectTotal).'.',
            ]);
        }
    }

    public function assertStoredTemplateTotal(ResultTemplate $template): void
    {
        $ids = $template->components->pluck('assessment_component_id')->all();
        $this->assertTemplateTotal((int) $template->section_id, $ids);
    }

    public function display(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
