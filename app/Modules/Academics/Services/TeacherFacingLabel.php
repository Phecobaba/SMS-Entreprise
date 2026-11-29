<?php

namespace App\Modules\Academics\Services;

class TeacherFacingLabel
{
    public function pair(?string $subject, ?string $class): string
    {
        return trim(($subject ?: 'Subject').' · '.($class ?: 'Class'));
    }

    public function arm(?string $class, ?string $arm): string
    {
        $arm = $arm === ClassPlacement::WHOLE_CLASS_NAME ? null : $arm;

        return trim(($class ?: 'Class').' '.($arm ?: ''));
    }

    public function armName(?string $arm): string
    {
        return $arm === ClassPlacement::WHOLE_CLASS_NAME ? '' : trim((string) $arm);
    }
}
