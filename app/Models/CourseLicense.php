<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CourseLicense extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw ValidationException::withMessages(['license' => 'O vínculo de licenciamento é permanente.']));
        static::deleting(fn () => throw ValidationException::withMessages(['license' => 'O vínculo de licenciamento é permanente.']));
    }

    protected function casts(): array
    {
        return ['attached_at' => 'immutable_datetime'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function schoolLicense(): BelongsTo
    {
        return $this->belongsTo(SchoolLicense::class);
    }
}
