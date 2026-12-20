<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class PaymentOfferMapping extends Model
{
    use HasFactory;

    protected $hidden = ['legacy_offer_id'];

    protected $attributes = ['purpose' => 'enrollment'];

    protected static function booted(): void
    {
        static::saving(function (PaymentOfferMapping $mapping): void {
            $valid = match ($mapping->purpose) {
                'enrollment' => $mapping->plan_id !== null && $mapping->licensing_package_id === null,
                'licensing' => $mapping->plan_id === null && $mapping->licensing_package_id !== null,
                default => false,
            };
            if (! $valid) {
                throw ValidationException::withMessages(['purpose' => 'Selecione um único destino para a oferta.']);
            }
        });
    }

    public function licensingPackage(): BelongsTo
    {
        return $this->belongsTo(LicensingPackage::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
