<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\School;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LicensingOfferWriter
{
    public function __construct(private LicensingContext $context, private LicensingSettings $settings) {}

    public function find(Course $course): ?LicensingOffer
    {
        abort_unless($this->context->producer()->id === $course->school_id && ! $course->isLicensed(), 403);

        return LicensingOffer::where('source_course_id', $course->id)->first();
    }

    public function save(Course $course, array $input): LicensingOffer
    {
        $school = $this->context->producer();
        abort_unless($school->id === $course->school_id, 403);
        $data = Validator::make($input, [
            'headline' => 'required|string|max:255', 'summary' => 'nullable|string|max:5000',
            'selection_mode' => 'required|in:all,selected', 'content_ids' => 'nullable|array|max:5000', 'content_ids.*' => 'integer|distinct',
            'free_ceilings' => 'nullable|array', 'free_ceilings.*' => 'required|in:public,registered,paid',
            'recovery_policy' => 'nullable|array:enabled,days,limit,free,block_certificate',
            'recovery_policy.enabled' => 'required_with:recovery_policy|boolean', 'recovery_policy.days' => 'required_with:recovery_policy|integer|between:0,365',
            'recovery_policy.limit' => 'required_with:recovery_policy|integer|between:0,10', 'recovery_policy.free' => 'required_with:recovery_policy|boolean',
            'recovery_policy.block_certificate' => 'required_with:recovery_policy|boolean',
        ])->validate();

        return DB::transaction(function () use ($school, $course, $data): LicensingOffer {
            $producer = School::lockForUpdate()->findOrFail($school->id);
            $source = Course::where('school_id', $producer->id)->lockForUpdate()->findOrFail($course->id);
            abort_unless($this->settings->producerEnabled($producer) && app(SchoolCapabilities::class)->manageLicensing(auth()->user(), $producer) && ! $source->isLicensed(), 403);
            $offer = LicensingOffer::where('source_course_id', $source->id)->lockForUpdate()->first() ?? new LicensingOffer;
            $policy = array_replace(LicensingOffer::DEFAULT_RECOVERY_POLICY, $data['recovery_policy'] ?? $offer->recovery_policy ?? []);
            $offer->forceFill(['producer_school_id' => $producer->id, 'source_course_id' => $source->id, 'public_key' => $offer->public_key ?? (string) Str::ulid(), 'headline' => $data['headline'], 'summary' => $data['summary'] ?? null, 'selection_mode' => $data['selection_mode'], 'recovery_policy' => $policy, 'revision' => $offer->exists ? $offer->revision + 1 : 1])->save();
            $contents = $source->contents()->where('status', 'published')->with('module')->get();
            $selected = $data['selection_mode'] === 'all' ? $contents : $contents->whereIn('id', $data['content_ids'] ?? []);
            if ($data['selection_mode'] === 'selected' && $selected->count() !== count($data['content_ids'] ?? [])) {
                throw ValidationException::withMessages(['content_ids' => 'Selecione conteúdos publicados deste curso.']);
            }
            $this->syncItems($offer, $selected, $data['free_ceilings'] ?? [], true);
            if ($offer->catalog_status === 'available') {
                app(CatalogMaterials::class)->schedule($offer, $this->items($offer), automatic: true);
            }

            return $offer;
        }, 3);
    }

    public function saveCover(LicensingOffer $offer, ?UploadedFile $file): void
    {
        Gate::authorize('update', $offer);
        app(CourseFiles::class)->withUploads($offer->sourceCourse, function (callable $store) use ($offer, $file): void {
            $current = LicensingOffer::lockForUpdate()->findOrFail($offer->id);
            Gate::authorize('update', $current);
            $current->forceFill(['cover_path' => $file ? $store($file, 'licensing-cover') : null])->save();
        });
    }

    public function items(LicensingOffer $offer): Collection
    {
        return DB::transaction(function () use ($offer): Collection {
            $current = LicensingOffer::lockForUpdate()->findOrFail($offer->id);
            $contents = $current->sourceCourse->contents()->where('status', 'published')->with('module')->get();
            if (app(SchoolCapabilities::class)->exclusive()) {
                $contents = $contents->filter(fn (Content $content): bool => app(LicensedCourseComposition::class)->usable($content));
            }
            if ($current->selection_mode === 'selected') {
                $contents = $contents->whereIn('id', DB::table('licensing_items')->where('offer_id', $current->id)->where('included', true)->pluck('content_id'));
            }
            $this->syncItems($current, $contents);

            return DB::table('licensing_items')->where('offer_id', $current->id)->where('included', true)->whereNull('withdrawn_at')->whereNotNull('content_id')->orderBy('id')->get();
        }, 3);
    }

    private function syncItems(LicensingOffer $offer, Collection $contents, array $ceilings = [], bool $explicit = false): void
    {
        $selectedIds = $contents->pluck('id')->all();
        $stale = DB::table('licensing_items')->where('offer_id', $offer->id)->where(fn ($query) => $query->whereNull('content_id')->orWhereNotIn('content_id', $selectedIds));
        if ($explicit) {
            (clone $stale)->where('included', true)->update(['included' => false]);
        }
        $stale->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
        $existing = DB::table('licensing_items')->where('offer_id', $offer->id)->get()->keyBy('source_key');
        foreach ($contents as $content) {
            $key = 'content-'.$content->id;
            $previous = $existing->get($key);
            $ceiling = $ceilings[$content->id] ?? $previous?->free_ceiling ?? $content->access_level;
            $revision = $this->revision($content, $ceiling);
            if ($previous && $previous->revision === $revision && $previous->withdrawn_at === null && $previous->included) {
                continue;
            }
            DB::table('licensing_items')->updateOrInsert(['offer_id' => $offer->id, 'source_key' => $key], ['content_id' => $content->id, 'included' => true, 'free_ceiling' => $ceiling, 'revision' => $revision, 'withdrawn_at' => null, 'updated_at' => now(), 'created_at' => $previous?->created_at ?? now()]);
        }
    }

    public function revision(Content $content, string $ceiling): string
    {
        return hash('sha256', json_encode([$content->only(['title', 'description', 'type', 'module_id', 'sort_order', 'video_url', 'pdf_path', 'file_version', 'material_format']), $content->module?->title, $ceiling], JSON_THROW_ON_ERROR));
    }

    public function savePackage(LicensingOffer $offer, array $input, ?int $id = null): LicensingPackage
    {
        Gate::authorize('update', $offer);
        $data = Validator::make($input, ['label' => 'required|string|max:255', 'quantity' => 'required|integer|between:1,10000', 'is_free' => 'required|boolean', 'price_cents' => 'required|integer|min:0|max:999999999', 'validity_days' => 'nullable|integer|between:1,3650', 'checkout_url' => 'nullable|url:https|max:2048', 'enabled' => 'required|boolean'])->validate();
        if (($data['is_free'] && (int) $data['price_cents'] !== 0) || (! $data['is_free'] && ($data['price_cents'] < 1 || blank($data['checkout_url'] ?? null) || parse_url($data['checkout_url'], PHP_URL_USER)))) {
            throw ValidationException::withMessages(['price_cents' => 'Pacotes gratuitos têm preço zero. Pacotes pagos exigem preço positivo e checkout HTTPS.']);
        }
        if ($data['is_free']) {
            $data['checkout_url'] = null;
        }

        return DB::transaction(function () use ($offer, $data, $id): LicensingPackage {
            School::lockForUpdate()->findOrFail($offer->producer_school_id);
            $current = LicensingOffer::lockForUpdate()->findOrFail($offer->id);
            Gate::authorize('update', $current);
            $package = $id ? $current->packages()->lockForUpdate()->findOrFail($id) : new LicensingPackage;
            if ($data['is_free'] && $data['enabled'] && $current->packages()->where('is_free', true)->where('enabled', true)->whereKeyNot($package->id)->exists()) {
                throw ValidationException::withMessages(['is_free' => 'Configure apenas um benefício gratuito por produto.']);
            }
            if ($package->exists && ($package->published_at || DB::table('licensing_order_items')->where('package_id', $package->id)->exists())) {
                $package->forceFill($data);
                if ($package->isDirty(['label', 'quantity', 'price_cents', 'is_free', 'validity_days', 'checkout_url'])) {
                    $package->refresh()->forceFill(['enabled' => false])->save();
                    $data += ['key' => $package->key, 'version' => $package->version + 1];
                    $package = new LicensingPackage;
                }
            }
            $package->forceFill($data + ['offer_id' => $current->id, 'key' => $package->key ?? (string) Str::ulid(), 'version' => $package->version ?? 1])->save();

            return $package;
        }, 3);
    }

    public function packages(LicensingOffer $offer, bool $publishedOnly = false): Collection
    {
        return $offer->packages()->where('enabled', true)->when($publishedOnly, fn ($query) => $query->whereNotNull('published_at'))->orderByDesc('is_free')->orderBy('price_cents')->get()->filter(fn (LicensingPackage $package): bool => $package->is_free || $this->paidReady($package));
    }

    public function paidReady(LicensingPackage $package): bool
    {
        $school = $package->offer->producer;

        return config('eduflow.licensing.paid_provider_verified') === true && filled($school->licensing_payment_secret) && filled($school->licensing_payment_account)
            && filled($package->checkout_url) && PaymentOfferMapping::where('school_id', $school->id)->where('purpose', 'licensing')
                ->where('licensing_package_id', $package->id)->whereNull('connection_id')->get()
                ->contains(fn (PaymentOfferMapping $mapping): bool => $this->financialWebhookReady($school, $mapping->external_product_id === null ? 'offer_only' : 'product_offer'));
    }

    /** @return array<string, bool> */
    public function globalChecks(School $school, ?int $catalogCount = null): array
    {
        return [
            'Cursos no catálogo' => $catalogCount === null ? app(PartnerCatalog::class)->catalog()->exists() : $catalogCount > 0,
            'Vendas de créditos habilitadas' => $this->settings->allowsNewSales($school),
            'E-mail ativo e testado' => $school->smtp_enabled && $school->smtp_verified_at,
            'Autenticação de créditos configurada' => filled($school->licensing_payment_secret) && filled($school->licensing_payment_account),
            'Provedor de pagamento homologado' => config('eduflow.licensing.paid_provider_verified') === true,
            'Webhook financeiro ativo por produto e oferta' => $this->financialWebhookReady($school, 'product_offer'),
        ];
    }

    public function globalMappings(School $school, array $packageIds): Collection
    {
        return $school->paymentOfferMappings()->where('purpose', 'licensing')->whereNull('connection_id')
            ->whereNotNull('external_product_id')->whereIn('licensing_package_id', $packageIds)->get()->keyBy('licensing_package_id');
    }

    private function financialWebhookReady(School $school, string $strategy): bool
    {
        return EnrollmentWebhook::where('school_id', $school->id)->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('provider')->orWhere('provider', '!=', 'kavoo'))
            ->where('identification_strategy', $strategy)->exists();
    }

    public function publish(LicensingOffer $offer, bool $enabled): void
    {
        Gate::authorize('update', $offer);
        DB::transaction(function () use ($offer, $enabled): void {
            School::lockForUpdate()->findOrFail($offer->producer_school_id);
            $current = LicensingOffer::lockForUpdate()->findOrFail($offer->id);
            Gate::authorize('update', $current);
            if ($enabled) {
                abort_if($current->sourceCourse->status === 'archived', 422, 'O curso de origem está arquivado.');
                if (! $current->producer->smtp_enabled || ! $current->producer->smtp_verified_at || $this->items($current)->isEmpty() || $this->packages($current)->isEmpty()) {
                    throw ValidationException::withMessages(['offer' => 'Configure e teste o envio por e-mail, escolha conteúdos e prepare pelo menos um pacote disponível.']);
                }
                if (app(SchoolCapabilities::class)->exclusive() && $current->sourceCourse->contents()->whereIn('id', $this->items($current)->pluck('content_id'))->with('pages')->get()->contains(fn (Content $content): bool => ! app(LicensedCourseComposition::class)->usable($content, true))) {
                    throw ValidationException::withMessages(['offer' => 'Confira os arquivos e vídeos do curso antes de publicar a oferta.']);
                }
                $current->packages()->whereIn('id', $this->packages($current)->pluck('id'))->whereNull('published_at')->update(['published_at' => now()]);
            }
            $current->forceFill(['enabled' => $enabled])->save();
        }, 3);
    }

    public function available(LicensingOffer $offer): bool
    {
        return $offer->enabled && $offer->sourceCourse->status !== 'archived'
            && $this->settings->allowsNewSales($offer->producer) && $offer->producer->smtp_enabled && $offer->producer->smtp_verified_at
            && ! $offer->sourceCourse->isLicensed() && $this->packages($offer, true)->isNotEmpty()
            && (! app(SchoolCapabilities::class)->exclusive() || $this->items($offer)->isNotEmpty());
    }

    public function publicOffer(string $school, string $course): LicensingOffer
    {
        $offer = LicensingOffer::where('enabled', true)->whereHas('producer', fn ($query) => $query->where('slug', $school)->where('status', 'active')->where('licensing_producer_enabled', true))->whereHas('sourceCourse', fn ($query) => $query->where('slug', $course)->where('status', '!=', 'archived'))->with(['producer', 'sourceCourse'])->firstOrFail();
        abort_unless($this->available($offer), 404);

        return $offer;
    }
}
