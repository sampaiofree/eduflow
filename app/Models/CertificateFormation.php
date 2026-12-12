<?php

namespace App\Models;

use Database\Factories\CertificateFormationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['school_id', 'course_id', 'name'])]
class CertificateFormation extends Model
{
    /** @use HasFactory<CertificateFormationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (CertificateFormation $formation): void {
            $formation->name = trim($formation->name);
            $formation->normalized_name = Str::lower($formation->name);
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'formation_id');
    }
}
