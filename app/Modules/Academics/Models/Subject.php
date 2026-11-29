<?php

namespace App\Modules\Academics\Models;

use App\Modules\Core\Models\Concerns\BelongsToTenant;
use App\Modules\Results\Models\Result;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use BelongsToTenant;

    protected $fillable = ['section_id', 'name', 'group_label', 'display_order'];

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function classSubjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }
}
