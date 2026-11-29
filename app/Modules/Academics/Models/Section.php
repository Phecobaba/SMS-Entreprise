<?php

namespace App\Modules\Academics\Models;

use App\Modules\Core\Models\Concerns\BelongsToTenant;
use App\Modules\Core\Models\User;
use App\Modules\Core\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'head_title', 'learner_term', 'principal_comment_mode', 'proprietor_comment_mode', 'classes_arranged_by', 'classes_arranged_at', 'registration_prefix', 'registration_code', 'result_subject_total', 'result_entry_mode'];

    protected function casts(): array
    {
        return ['classes_arranged_at' => 'datetime', 'result_subject_total' => 'decimal:2'];
    }

    public function classesArrangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'classes_arranged_by');
    }

    public function heads(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'section_user')
            ->withPivot('school_id', 'is_head')
            ->withPivotValue('is_head', true)
            ->wherePivot('school_id', app(TenantContext::class)->id())
            ->wherePivot('is_head', true)
            ->withTimestamps();
    }

    public function levels(): HasMany
    {
        return $this->hasMany(AcademicLevel::class);
    }
}
