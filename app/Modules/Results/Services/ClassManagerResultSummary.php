<?php

namespace App\Modules\Results\Services;

use App\Modules\Academics\Services\AcademicCalendar;
use App\Modules\Results\Models\Result;
use Illuminate\Support\Collection;

class ClassManagerResultSummary
{
    public function forArms(array $armIds): Collection
    {
        $armIds = collect($armIds)->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        $term = app(AcademicCalendar::class)->currentTerm();
        $empty = fn (int $armId): array => [
            'arm_id' => $armId,
            'total' => 0,
            'draft' => 0,
            'submitted' => 0,
            'returned' => 0,
        ];

        if (! $term || $armIds->isEmpty()) {
            return $armIds->mapWithKeys(fn (int $armId): array => [$armId => $empty($armId)]);
        }

        $rows = Result::where('term_id', $term->id)
            ->whereIn('class_arm_id', $armIds)
            ->selectRaw('class_arm_id, status, count(*) as aggregate')
            ->groupBy('class_arm_id', 'status')
            ->get()
            ->groupBy('class_arm_id');

        return $armIds->mapWithKeys(function (int $armId) use ($rows, $empty): array {
            $summary = $empty($armId);
            foreach ($rows->get($armId, collect()) as $row) {
                $count = (int) $row->aggregate;
                $summary['total'] += $count;
                match ($row->status) {
                    'Draft' => $summary['draft'] += $count,
                    'Submitted' => $summary['submitted'] += $count,
                    'Rejected' => $summary['returned'] += $count,
                    default => null,
                };
            }

            return [$armId => $summary];
        });
    }
}
