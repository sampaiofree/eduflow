<?php

namespace App\Models;

use App\Services\CourseCover;
use App\Services\CourseFiles;
use App\Services\VideoUrl;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'school_id', 'title', 'certificate_title', 'slug', 'description', 'cover_path', 'cover_design', 'meta_pixel_id', 'requires_commercial_review', 'capture_enabled', 'offers_visibility', 'conversion_texts', 'meta_access_token',
    'status', 'bar_plan_id', 'bar_headline', 'bar_button_text', 'recommended_plan_id', 'default_home_variant',
    'plans_layout', 'default_plan_variant', 'plan_page_title', 'plan_page_description',
    'certificate_page_title', 'certificate_page_description', 'presentation_enabled', 'presentation_style',
    'registration_display', 'registration_required', 'presentation_show_plans', 'presentation_description',
    'presentation_video_url', 'learning_title', 'learning_description', 'presentation_benefits', 'presentation_testimonials', 'commercial_bar_enabled',
])]
#[Hidden(['cover_variants', 'meta_access_token', 'first_enrolled_at', 'licensing_import_pending'])]
class Course extends Model
{
    use HasFactory;

    public const DEFAULT_BAR_HEADLINE = 'Invista no seu futuro';

    public const DEFAULT_BAR_BUTTON_TEXT = 'Ver planos';

    public const DEFAULT_HOME_VARIANT = 'comercial';

    public const HOME_VARIANTS = ['comercial' => 'Comercial', 'minimalista' => 'Minimalista'];

    public const PLANS_LAYOUTS = ['vertical' => 'Lista vertical (padrão)', 'carousel' => 'Carrossel horizontal'];

    public const PLAN_VARIANTS = ['completos' => 'Completos', 'compactos' => 'Compactos'];

    public const array CONVERSION_TEXTS = [
        'register' => 'Fazer cadastro grátis',
        'plans' => 'Ver planos e preços',
        'title' => 'Cadastro gratuito',
        'description' => 'Preencha os dois campos para começar a estudar. A compra de um plano é opcional.',
        'bar_headline' => '',
        'bar' => 'Liberar materiais',
        'submit' => 'Liberar acesso',
        'locked' => 'Disponível após cadastro',
        'unlocked' => 'Liberado pelo cadastro',
        'success' => 'Seu acesso está liberado. Escolha como continuar.',
        'available' => 'Disponível',
        'paid' => 'Disponível nos planos',
        'certificate' => 'Ver plano',
    ];

    public const array RECOMMENDED_SALES_TEXTS = [
        'conversion_texts' => [
            ...self::CONVERSION_TEXTS,
            'title' => 'Faça seu cadastro grátis',
            'description' => 'Informe seu nome e WhatsApp para continuar. A compra de um plano é opcional.',
            'bar_headline' => 'Comece grátis',
            'bar' => 'Cadastrar grátis',
            'submit' => 'Concluir cadastro grátis',
            'locked' => 'Cadastre-se para acessar',
            'unlocked' => 'Acesso liberado',
            'success' => 'Tudo pronto! Escolha como continuar.',
            'available' => 'Acesse agora',
        ],
        'bar_headline' => 'Escolha seu plano',
        'bar_button_text' => 'Ver planos',
        'learning_title' => 'O que você vai aprender',
        'plan_page_title' => 'Escolha o plano para você',
        'plan_page_description' => null,
        'certificate_page_title' => 'Escolha o seu certificado',
        'certificate_page_description' => 'Conheça as certificações incluídas nos planos.',
    ];

    public function conversionText(string $key): string
    {
        return filled($this->conversion_texts[$key] ?? null) ? $this->conversion_texts[$key] : self::CONVERSION_TEXTS[$key];
    }

    protected $attributes = ['plans_layout' => 'vertical', 'status' => 'draft', 'capture_enabled' => false, 'offers_visibility' => 'after_register', 'requires_commercial_review' => false,
        'presentation_enabled' => false, 'presentation_style' => 'C', 'registration_display' => 'button',
        'registration_required' => false, 'presentation_show_plans' => false, 'commercial_bar_enabled' => true];

    protected function casts(): array
    {
        return ['requires_commercial_review' => 'boolean', 'cover_variants' => 'array', 'cover_design' => 'array', 'capture_enabled' => 'boolean', 'conversion_texts' => 'array', 'meta_access_token' => 'encrypted',
            'presentation_enabled' => 'boolean', 'registration_required' => 'boolean', 'presentation_show_plans' => 'boolean',
            'presentation_benefits' => 'array', 'presentation_testimonials' => 'array', 'commercial_bar_enabled' => 'boolean', 'first_enrolled_at' => 'immutable_datetime', 'first_published_at' => 'immutable_datetime', 'licensing_import_pending' => 'boolean'];
    }

    /** @return array{version: int, palette: string, icon: string, category?: ?string}|null */
    public function coverDesign(): ?array
    {
        return $this->cover_design ?? ($this->cover_path ? null : CourseCover::DEFAULT_DESIGN);
    }

    #[Scope]
    protected function withCoverCounts(Builder $query, ?Lead $student = null): void
    {
        $visible = static function (Builder $contents) use ($student): void {
            $contents->where('status', 'published');
            if ($student) {
                $contents->where(fn (Builder $items) => $items->whereIn('access_level', ['public', 'registered'])
                    ->orWhereHas('plans.enrollments', fn (Builder $enrollments) => $enrollments
                        ->where('lead_id', $student->id)->where('school_id', $student->school_id)
                        ->whereColumn('enrollments.course_id', 'contents.course_id')->where('status', 'active')));
            }
        };

        $query->withCount([
            'contents as cover_lessons' => fn (Builder $contents) => $contents->where('type', 'video')->where($visible),
            'modules as cover_modules' => fn (Builder $modules) => $modules->whereHas('contents', $visible),
        ]);
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->where('status', 'published')->where('licensing_import_pending', false);
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            foreach (['bar_headline', 'bar_button_text', 'plan_page_title', 'certificate_page_title'] as $key) {
                if (is_string($course->$key)) {
                    $course->$key = trim($course->$key) === '' ? null : trim($course->$key);
                }
            }
            Validator::make(array_replace($course->getAttributes(), $course->only(['conversion_texts', 'presentation_benefits', 'presentation_testimonials', 'cover_design'])), [
                ...CourseCover::rules(),
                'school_id' => ['required', Rule::exists('schools', 'id')], 'title' => 'required|string|max:255', 'certificate_title' => 'nullable|string|max:255',
                'slug' => ['required', 'max:150', Rule::notIn($course->isDirty('slug') ? ['login', 'logout', 'alterar-senha', 'esqueci-minha-senha', 'redefinir-senha', 'meus-cursos', 'marca-escola'] : []), 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('courses')->where('school_id', $course->school_id)->ignore($course->id)],
                'status' => 'required|in:draft,published,archived', 'meta_pixel_id' => 'nullable|regex:/^[0-9]{5,25}$/',
                'bar_headline' => 'nullable|string|max:80',
                'bar_button_text' => 'nullable|string|max:32',
                'default_home_variant' => ['nullable', Rule::in(array_keys(self::HOME_VARIANTS))],
                'plans_layout' => ['required', Rule::in(array_keys(self::PLANS_LAYOUTS))],
                'default_plan_variant' => ['nullable', Rule::in(array_keys(self::PLAN_VARIANTS))],
                'plan_page_title' => 'nullable|string|max:255',
                'plan_page_description' => 'nullable|string|max:10000',
                'certificate_page_title' => 'nullable|string|max:255',
                'certificate_page_description' => 'nullable|string|max:10000',
                'capture_enabled' => 'required|boolean',
                'offers_visibility' => 'required|in:after_register,immediate',
                'presentation_enabled' => 'required|boolean',
                'presentation_style' => 'required|in:B,C',
                'registration_display' => 'required|in:inline,button',
                'registration_required' => 'required|boolean',
                'presentation_show_plans' => 'required|boolean',
                'commercial_bar_enabled' => 'required|boolean',
                'presentation_description' => 'nullable|string|max:3000',
                'presentation_video_url' => 'nullable|string|max:2048',
                'learning_title' => 'nullable|string|max:255',
                'learning_description' => 'nullable|string|max:3000',
                'presentation_benefits' => 'nullable|array|list|max:20',
                'presentation_benefits.*' => 'required|string|max:500',
                'presentation_testimonials' => 'nullable|array|list|max:20',
                'presentation_testimonials.*' => 'required|array:name,text,rating,authorized,photo',
                'presentation_testimonials.*.name' => 'required|string|max:120',
                'presentation_testimonials.*.text' => 'required|string|max:1000',
                'presentation_testimonials.*.rating' => 'nullable|integer|between:1,5',
                'presentation_testimonials.*.authorized' => 'required|boolean',
                'presentation_testimonials.*.photo' => 'nullable|string|max:255',
                'conversion_texts' => 'nullable|array:'.implode(',', array_keys(self::CONVERSION_TEXTS)),
                'conversion_texts.bar_headline' => 'nullable|string|max:80',
                'conversion_texts.unlocked' => 'nullable|string|max:80',
                'conversion_texts.*' => 'nullable|string|max:500',
            ])->validate();
            if (filled($course->presentation_video_url) && ! app(VideoUrl::class)->embed($course->presentation_video_url)) {
                throw ValidationException::withMessages(['presentation_video_url' => 'Informe um link de vídeo de um provedor aceito.']);
            }
            if ($course->exists && $course->isDirty('school_id')) {
                throw ValidationException::withMessages(['school_id' => 'A escola de um curso existente não pode ser alterada.']);
            }
            foreach (['bar_plan_id', 'recommended_plan_id'] as $key) {
                if ($course->$key && ! $course->plans()->whereKey($course->$key)->exists()) {
                    throw ValidationException::withMessages([$key => 'Selecione um plano deste curso.']);
                }
            }
            if ($course->isDirty('cover_path')) {
                if (! $course->isDirty('cover_variants')) {
                    $course->cover_variants = null;
                }
                if ($course->cover_path) {
                    app(CourseFiles::class)->validatePath($course->cover_path, $course, 'image');
                }
            }
        });
    }

    public function acceptsRegistration(): bool
    {
        return $this->capture_enabled;
    }

    public function presentationConfiguration(): string
    {
        return 'vitrine.shared';
    }

    /** @return array{title: string, description: string} */
    public function planPageIntroduction(): array
    {
        return [
            'title' => $this->plan_page_title ?? self::RECOMMENDED_SALES_TEXTS['plan_page_title'],
            'description' => $this->plan_page_description ?? $this->school->plan_purchase_notice ?? $this->school->defaultPlanPurchaseNotice(),
        ];
    }

    /** @return array{title: string, description: string} */
    public function certificatePageIntroduction(): array
    {
        return [
            'title' => $this->certificate_page_title ?? self::RECOMMENDED_SALES_TEXTS['certificate_page_title'],
            'description' => $this->certificate_page_description ?? self::RECOMMENDED_SALES_TEXTS['certificate_page_description'],
        ];
    }

    public function effectiveCertificateTitle(): string
    {
        return filled($this->certificate_title) ? trim($this->certificate_title) : $this->title;
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function courseLicenses(): HasMany
    {
        return $this->hasMany(CourseLicense::class);
    }

    public function isLicensed(): bool
    {
        return $this->courseLicenses()->exists();
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class);
    }

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    public function barPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'bar_plan_id');
    }

    public function recommendedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'recommended_plan_id');
    }
}
