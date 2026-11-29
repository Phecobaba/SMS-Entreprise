<?php

namespace App\Modules\Academics\Models;

use App\Modules\Core\Models\Concerns\BelongsToTenant;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassArm extends Model
{
    use BelongsToTenant;

    protected $fillable = ['class_id', 'name', 'is_whole_class', 'form_teacher_user_id'];

    protected function casts(): array
    {
        return ['is_whole_class' => 'boolean'];
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn (mixed $value): string => $this->is_whole_class ? '' : (string) $value);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_whole_class', false);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function formTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'form_teacher_user_id');
    }
}
