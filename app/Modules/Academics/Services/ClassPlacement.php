<?php

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Academics\Models\SchoolClass;
use Illuminate\Validation\ValidationException;

class ClassPlacement
{
    public const WHOLE_CLASS_NAME = '__whole_class__';

    public function resolve(SchoolClass $class, mixed $armId): ClassArm
    {
        $visibleArms = $class->arms()->get();
        $submitted = filled($armId) ? ClassArm::find((int) $armId) : null;

        if ($visibleArms->isNotEmpty()) {
            if (! $submitted || $submitted->is_whole_class || (int) $submitted->class_id !== (int) $class->id) {
                throw ValidationException::withMessages([
                    'class_arm_id' => 'Choose an Arm that belongs to the selected Class.',
                ]);
            }

            return $submitted;
        }

        if ($submitted && (! $submitted->is_whole_class || (int) $submitted->class_id !== (int) $class->id)) {
            throw ValidationException::withMessages([
                'class_arm_id' => 'This Class has no Arms. Leave the Arm empty.',
            ]);
        }

        return $submitted ?: $this->wholeClassGroup($class);
    }

    public function wholeClassGroup(SchoolClass $class): ClassArm
    {
        return ClassArm::firstOrCreate(
            ['class_id' => $class->id, 'name' => self::WHOLE_CLASS_NAME],
            ['is_whole_class' => true],
        );
    }
}
