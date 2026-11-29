<?php

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\ClassArm;
use App\Modules\Assignments\Models\ParentProfile;
use App\Modules\Core\Models\Concerns\BelongsToTenant;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use BelongsToTenant;

    public const STATUS_ACTIVE = 'Active';

    public const STATUS_AWAITING = 'Awaiting admission';

    public const STATUS_GRADUATED = 'Graduated';

    protected $fillable = ['registration_number', 'user_id', 'class_arm_id', 'candidate_id', 'status', 'awaiting_from_class_arm_id', 'awaiting_admission_at', 'admission_date', 'date_of_birth'];

    protected function casts(): array
    {
        return ['admission_date' => 'date', 'date_of_birth' => 'date', 'awaiting_admission_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'class_arm_id');
    }

    public function awaitingFromClassArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'awaiting_from_class_arm_id');
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(ParentProfile::class, 'parent_student', 'student_id', 'parent_id')
            ->withPivot('school_id');
    }

    public function registrationHistory(): HasMany
    {
        return $this->hasMany(StudentRegistrationNumberHistory::class)->latest('changed_at');
    }
}
