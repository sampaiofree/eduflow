<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class SchoolLicense extends Model
{
    use HasFactory;

    protected $attributes = ['state' => 'active'];

    protected static function booted(): void
    {
        static::saving(function (SchoolLicense $license): void {
            if ((int) $license->producer_school_id === (int) $license->licensee_school_id || ($license->exists && $license->isDirty(['offer_id', 'producer_school_id', 'licensee_school_id']))) {
                throw ValidationException::withMessages(['license' => 'A origem e a escola licenciada são permanentes e devem ser distintas.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['suspended_at' => 'immutable_datetime'];
    }

    #[Scope]
    protected function commerciallyBlocked(Builder $query): void
    {
        $query->where(fn (Builder $license): Builder => $license->where('state', '!=', 'active')
            ->orWhere('restriction', 'commercial')
            ->orWhereHas('offer', fn (Builder $offer): Builder => $offer->where('catalog_status', 'commercial')));
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(LicensingOffer::class, 'offer_id');
    }

    public function producer(): BelongsTo
    {
        return $this->belongsTo(School::class, 'producer_school_id');
    }

    public function licensee(): BelongsTo
    {
        return $this->belongsTo(School::class, 'licensee_school_id');
    }

    public function courseLicenses(): HasMany
    {
        return $this->hasMany(CourseLicense::class);
    }
}
