<?php

namespace App\Models;

use App\Services\CourseFiles;
use App\Services\SchoolIntegrationSettings;
use App\Services\SchoolLegalDocuments;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Fillable(['name', 'slug', 'logo_path', 'primary_color', 'cta_color', 'whatsapp', 'legal_info', 'footer_notice', 'plan_purchase_notice', 'terms_url', 'privacy_url', 'terms_text', 'privacy_text', 'meta_pixel_id', 'status', 'default_home_variant', 'default_plan_variant', 'tracking_notice_enabled', 'tracking_requires_consent', 'tracking_notice', 'tracking_button', 'meta_access_token', 'faq'])]
#[Hidden(['meta_access_token', 'faq', 'certificate_template_front_path', 'certificate_template_back_path', 'certificate_layout_map', 'smtp_password', 'chait_webhook_url', 'chait_messages', 'enrollment_api_token_hash', 'licensing_producer_enabled', 'licensing_payment_secret', 'licensing_payment_account'])]
class School extends Model
{
    use HasFactory;

    public const string META_PIXEL_ID_PATTERN = '/\A[0-9]{5,25}\z/';

    public const DEFAULT_LAYOUTS = [
        'default_home_variant' => Course::DEFAULT_HOME_VARIANT,
        'default_plan_variant' => 'completos',
    ];

    public const array RECOMMENDED_COLORS = ['primary_color' => '#06498F', 'cta_color' => '#087E30'];

    protected $attributes = ['status' => 'active', 'licensing_producer_enabled' => false] + self::RECOMMENDED_COLORS + self::DEFAULT_LAYOUTS;

    protected function casts(): array
    {
        return [
            'tracking_notice_enabled' => 'boolean',
            'tracking_requires_consent' => 'boolean',
            'meta_access_token' => 'encrypted',
            'faq' => 'array',
            'certificate_layout_map' => 'array',
            'smtp_enabled' => 'boolean',
            'smtp_port' => 'integer',
            'smtp_password' => 'encrypted',
            'chait_enabled' => 'boolean',
            'chait_verified_at' => 'immutable_datetime',
            'chait_webhook_url' => 'encrypted',
            'chait_messages' => 'array',
            'licensing_producer_enabled' => 'boolean',
            'smtp_verified_at' => 'immutable_datetime',
            'licensing_payment_secret' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (School $school): void {
            $school->operating_mode = 'licensed';
        });
        static::saving(function (School $school): void {
            if ($school->exists && $school->isDirty([...SchoolIntegrationSettings::SMTP_FIELDS, 'smtp_password'])) {
                $school->smtp_verified_at = null;
            }
            if ($school->exists && $school->isDirty(['chait_enabled', 'chait_webhook_url'])) {
                $school->chait_verified_at = null;
            }
            if (is_string($school->meta_pixel_id)) {
                $pixelId = trim($school->meta_pixel_id);
                $school->meta_pixel_id = $pixelId === '' ? null : $pixelId;
            }

            Validator::make(array_replace($school->getAttributes(), ['faq' => $school->faq]), [
                'name' => 'required|string|max:255',
                'slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:100', Rule::notIn(config('eduflow.reserved_slugs')), Rule::unique('schools')->ignore($school->id)],
                'primary_color' => 'required|regex:/^#[0-9a-fA-F]{6}$/', 'cta_color' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
                'status' => 'required|in:active,inactive', 'whatsapp' => 'nullable|regex:/^[1-9][0-9]{9,14}$/',
                'tracking_notice_enabled' => 'sometimes|boolean', 'tracking_requires_consent' => 'sometimes|boolean',
                'tracking_notice' => 'nullable|string|max:255', 'tracking_button' => 'nullable|string|max:48',
                'terms_url' => 'nullable|url:https|max:2048', 'privacy_url' => 'nullable|url:https|max:2048',
                'terms_text' => 'nullable|string|max:10000', 'privacy_text' => 'nullable|string|max:10000',
                'meta_pixel_id' => ['nullable', 'string', 'regex:'.self::META_PIXEL_ID_PATTERN],
                'faq' => 'nullable|array|list|max:100',
                'faq.*' => 'required|array:question,answer',
                'faq.*.question' => 'required|string|max:255',
                'faq.*.answer' => 'required|string|max:10000',
                'footer_notice' => 'nullable|string|max:10000',
                'plan_purchase_notice' => 'nullable|string|max:10000',
                'default_home_variant' => ['required', Rule::in(array_keys(Course::HOME_VARIANTS))],
                'default_plan_variant' => ['required', Rule::in(array_keys(Course::PLAN_VARIANTS))],
            ])->validate();
            if ($school->logo_path && $school->isDirty('logo_path')) {
                app(CourseFiles::class)->validatePath($school->logo_path, $school, 'image');
            }
        });
    }

    public function defaultPlanPurchaseNotice(): string
    {
        return "A compra e o acesso ao conteúdo pago acontecem na plataforma externa indicada pela {$this->name}.";
    }

    public function effectiveTermsUrl(): string
    {
        return filled($this->terms_url) ? $this->terms_url : route('public.school.terms', ['school' => $this->slug]);
    }

    public function effectivePrivacyUrl(): string
    {
        return filled($this->privacy_url) ? $this->privacy_url : route('public.school.privacy', ['school' => $this->slug]);
    }

    public function effectiveTermsText(): string
    {
        return filled($this->terms_text) ? $this->terms_text : SchoolLegalDocuments::TERMS_TEXT;
    }

    public function effectivePrivacyText(): string
    {
        return filled($this->privacy_text) ? $this->privacy_text : SchoolLegalDocuments::PRIVACY_TEXT;
    }

    public function privacyNoticeVersion(): string
    {
        if (filled($this->privacy_url)) {
            return 'v1:'.hash('sha256', $this->privacy_url);
        }

        return 'v2:'.hash('sha256', json_encode([
            'name' => $this->name,
            'legal_info' => $this->legal_info,
            'whatsapp' => $this->whatsapp,
            'text' => $this->effectivePrivacyText(),
        ], JSON_THROW_ON_ERROR));
    }

    public function storageSetting(): HasOne
    {
        return $this->hasOne(SchoolStorageSetting::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function enrollmentWebhooks(): HasMany
    {
        return $this->hasMany(EnrollmentWebhook::class);
    }

    public function paymentOfferMappings(): HasMany
    {
        return $this->hasMany(PaymentOfferMapping::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
