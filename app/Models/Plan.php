<?php

namespace App\Models;

use App\Services\SchoolCapabilities;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['certificate_hours', 'upsell_enabled', 'upsell_plan_id', 'school_id', 'course_id', 'name', 'subtitle', 'price_cents', 'benefits', 'checkout_url', 'checkout_mode', 'pix_code', 'button_text', 'delivery_info', 'highlight_text', 'status', 'sort_order'])]
#[Hidden(['pix_code'])]
class Plan extends CourseRecord
{
    use HasFactory;

    public const array RECOMMENDED_TEXTS = ['button_text' => 'Escolher plano', 'highlight_text' => 'Recomendado'];

    protected $attributes = ['checkout_mode' => 'external', 'status' => 'inactive', 'sort_order' => 0, ...self::RECOMMENDED_TEXTS, 'benefits' => '[]'];

    protected function casts(): array
    {
        return ['certificate_hours' => 'integer', 'upsell_enabled' => 'boolean', 'price_cents' => 'integer', 'benefits' => 'array'];
    }

    public static function supportsPix(School $school): bool
    {
        return $school->partner_since || app(SchoolCapabilities::class)->isLicensed($school);
    }

    public function paymentOfferMappings(): HasMany
    {
        return $this->hasMany(PaymentOfferMapping::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function contents(): BelongsToMany
    {
        return $this->belongsToMany(Content::class)->withPivot(['school_id', 'course_id']);
    }

    public function formattedPrice(): string
    {
        return self::formatPriceCents((int) $this->price_cents);
    }

    public static function formatPriceCents(int $cents): string
    {
        return 'R$ '.number_format(intdiv($cents, 100), 0, ',', '.').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
