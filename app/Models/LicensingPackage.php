<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicensingPackage extends Model
{
    use HasFactory;

    protected $attributes = ['enabled' => false, 'is_free' => false, 'version' => 1, 'bonus_credits' => 0];

    protected $hidden = ['free_slot'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'global_credits' => 'boolean', 'is_free' => 'boolean', 'quantity' => 'integer', 'bonus_credits' => 'integer', 'price_cents' => 'integer', 'original_price_cents' => 'integer', 'validity_days' => 'integer', 'published_at' => 'immutable_datetime'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(LicensingOffer::class, 'offer_id');
    }
}
