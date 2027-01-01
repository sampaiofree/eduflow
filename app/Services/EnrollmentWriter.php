<?php

namespace App\Services;

use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\IssuedCertificate;
use App\Models\Lead;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class EnrollmentWriter
{
    public function __construct(private SchoolContext $context, private CourseAccess $access, private EnrollmentChaitDelivery $chaitDelivery) {}

    public function create(User $admin, array $input, ?Lead $contact = null): Enrollment
    {
        return $this->createWithAccess($admin, $input, $contact)[0];
    }

    /** @return array{Enrollment, ?string, list<string>} Only manual delivery exposes the new password to the administrator. */
    public function createWithAccess(User $admin, array $input, ?Lead $contact = null): array
    {
        $school = $this->school($admin);
        [$enrollment, $password, $created] = $this->store($school, $input, $contact);
        if ($created) {
            $this->audit($admin, $enrollment, 'created');
            $this->dispatch($enrollment, $password);
        }

        $channels = self::availableChannels($school, $enrollment->lead);

        return [$enrollment, $channels === [] ? $password : null, $channels];
    }

    /** @return array{0: Enrollment, 1: bool} */
    public function createFromApi(School $school, #[SensitiveParameter] string $tokenHash, array $input): array
    {
        [$enrollment, $password, $created] = $this->store($school, $input, tokenHash: $tokenHash);
        if ($created) {
            Log::info('Matrícula criada pela API', ['school_id' => $school->id, 'enrollment_id' => $enrollment->id]);
            $this->dispatch($enrollment, $password);
        }

        return [$enrollment, $created];
    }

    /** @return array{purchase_id: int, status: string, processing_status: string, created: bool, results: array, enrollment_id: ?int} */
    public function createFromWebhook(EnrollmentWebhook $webhook, #[SensitiveParameter] string $keyHash, #[SensitiveParameter] string $json, #[SensitiveParameter] ?string $signature = null): array
    {
        if ($webhook->provider === 'kavoo') {
            app(KavooEnrollment::class)->verify($webhook, $json, $signature);
        } elseif ($webhook->school->partner_since) {
            $event = app(EnrollmentWebhookPayload::class)->decode($json);
            $approved = ['SALE_APPROVED', 'approved'];
            $status = $event->status->code ?? $event->status ?? $event->event ?? null;
            if (! in_array($status, $approved, true) || ! in_array($event->event ?? $status, $approved, true)
                || ($event->test ?? false) !== false || ($event->is_test ?? false) !== false || ($event->sandbox ?? false) !== false) {

                throw ValidationException::withMessages(['payment' => 'O evento não confirma uma venda aprovada.']);
            }
        }
        $data = app(EnrollmentWebhookPayload::class)->interpret($json, $webhook->mapping ?? [], $webhook->identification_strategy);

        $items = $webhook->identification_strategy === 'product_offer' ? $data['commercial_items'] : array_map(fn ($code) => ['offer_id' => $code, 'product_id' => null], $data['external_offer_ids']);
        foreach ($items as $item) {
            if (PaymentOfferMapping::where('school_id', $webhook->school_id)->where('external_product_id', $item['product_id'])->where('external_offer_id', $item['offer_id'])->where('purpose', 'licensing')->exists()) {
                throw ValidationException::withMessages(['payment' => 'A confirmação financeira autenticada é necessária para liberar créditos.']);
            }
        }

        return $this->processWebhookPurchase($webhook, $keyHash, $data);
    }

    public function createFromFinancialWebhook(EnrollmentWebhook $webhook, array $data): array
    {
        return $this->processWebhookPurchase($webhook, $webhook->key_hash, $data);
    }

    public function retryWebhookPurchase(EnrollmentWebhook $webhook, int $purchaseId): array
    {
        app(EnrollmentWebhookSettings::class)->authorize($webhook->school);
        $purchase = EnrollmentWebhookPurchase::where('school_id', $webhook->school_id)
            ->where('enrollment_webhook_id', $webhook->id)->findOrFail($purchaseId);

        return $this->processWebhookPurchase($webhook, $webhook->key_hash, array_replace($purchase->data, ['identification_strategy' => $purchase->identification_strategy]));
    }

    private function processWebhookPurchase(EnrollmentWebhook $webhook, string $keyHash, #[SensitiveParameter] array $data): array
    {
        return DB::transaction(function () use ($webhook, $keyHash, $data): array {
            $schoolQuery = School::whereKey($webhook->school_id)->where('status', 'active');
            if (DB::getDriverName() === 'sqlite') {
                $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
            }
            $school = $schoolQuery->lockForUpdate()->first();
            $current = EnrollmentWebhook::where('school_id', $webhook->school_id)->lockForUpdate()->find($webhook->id);
            abort_unless($school && $current && hash_equals($current->key_hash, $keyHash), 401, 'Credencial inválida.');
            abort_unless($current->enabled && ! $current->isTesting(), 422, 'Integração desativada.');
            $strategy = $data['identification_strategy'] ?? 'offer_only';
            $compound = $strategy === 'product_offer';
            $codes = $data['external_offer_ids'];
            sort($codes, SORT_STRING);
            $items = $compound ? $data['commercial_items'] : array_map(fn (string $code): array => ['product_id' => null, 'offer_id' => $code], $data['external_offer_ids']);
            $purchaseIdentity = isset($data['external_reference'])
                ? ['transaction', $data['external_reference']]
                : ['offers', $codes, $this->access->whatsapp($data['whatsapp'])];
            if ($compound) {
                $sortedItems = $items;
                usort($sortedItems, fn (array $left, array $right): int => strcmp(json_encode($left, JSON_THROW_ON_ERROR), json_encode($right, JSON_THROW_ON_ERROR)));
                $purchaseIdentity = ['product_offer', isset($data['external_reference'])
                    ? ['transaction', $data['external_reference']]
                    : ['items', $sortedItems, $this->access->whatsapp($data['whatsapp'])]];
            }
            $purchaseReference = hash('sha256', json_encode($purchaseIdentity, JSON_THROW_ON_ERROR));
            $purchase = EnrollmentWebhookPurchase::where('school_id', $school->id)->where('enrollment_webhook_id', $current->id)
                ->where('reference', $purchaseReference)->lockForUpdate()->first();
            if ($purchase) {
                $previous = $purchase->data;
                if ($current->provider === 'kavoo') {
                    $prior = $previous['commercial_items'];
                    sort($prior);
                    $incoming = $items;
                    sort($incoming);
                    abort_unless($incoming === $prior, 409, 'Conferir itens da compra existente.');
                }
                abort_unless($previous['name'] === $data['name'] && Str::lower(trim($previous['email'])) === Str::lower(trim($data['email']))
                    && $this->access->whatsapp($previous['whatsapp']) === $this->access->whatsapp($data['whatsapp']), 409, 'Referência já utilizada com dados diferentes.');
                $data['external_offer_ids'] = array_values(array_unique([...$previous['external_offer_ids'], ...$data['external_offer_ids']], SORT_STRING));
                if ($compound) {
                    $mergedItems = [];
                    foreach ([...$previous['commercial_items'], ...$items] as $item) {
                        $mergedItems[json_encode($item, JSON_THROW_ON_ERROR)] = $item;
                    }
                    $items = $data['commercial_items'] = array_values($mergedItems);
                } else {
                    $items = array_map(fn (string $code): array => ['product_id' => null, 'offer_id' => $code], $data['external_offer_ids']);
                }
            } else {
                $purchase = new EnrollmentWebhookPurchase;
                $purchase->forceFill(['school_id' => $school->id, 'enrollment_webhook_id' => $current->id, 'reference' => $purchaseReference, 'identification_strategy' => $strategy]);
            }
            $results = [];
            $createdEnrollments = [];
            $password = null;
            foreach ($items as $item) {
                $code = $item['offer_id'];
                $product = $item['product_id'];
                $identity = ['offer_id' => $code, ...($compound ? ['product_id' => $product] : [])];
                $source = 'payment_webhook_'.$current->id;
                $legacyReference = isset($data['external_reference'])
                    ? 'tx_v1_'.hash('sha256', $data['external_reference'])
                    : 'offer_v1_'.hash('sha256', json_encode([$code, $this->access->whatsapp($data['whatsapp'])], JSON_THROW_ON_ERROR));
                $reference = isset($data['external_reference'])
                    ? 'tx_v2_'.hash('sha256', json_encode([$school->id, $current->id, $data['external_reference'], $code], JSON_THROW_ON_ERROR))
                    : $legacyReference;
                if ($compound) {
                    $reference = 'product_v1_'.hash('sha256', json_encode([$school->id, $current->id,
                        isset($data['external_reference']) ? ['transaction', $data['external_reference']] : ['whatsapp', $this->access->whatsapp($data['whatsapp'])],
                        $product, $code], JSON_THROW_ON_ERROR));
                }
                $existing = Enrollment::where('school_id', $school->id)->where('source', $source)
                    ->whereIn('external_reference', $compound ? [$reference] : [$reference, $legacyReference])
                    ->where('external_product_id', $product)->where('external_offer_id', $code)->lockForUpdate()->first();
                if ($existing) {
                    $reference = $existing->external_reference;
                    $planId = $existing->plan_id;
                    $courseId = $existing->course_id;
                } else {
                    $offer = PaymentOfferMapping::where('school_id', $school->id)->where('purpose', 'enrollment')->where('connection_id', $current->provider === 'kavoo' ? $current->id : null)->where('external_product_id', $product)->where('external_offer_id', $code)->sharedLock()->first();
                    $plan = $offer ? Plan::where('school_id', $school->id)->where('status', 'active')->whereHas('course', fn ($query) => $query
                        ->where('school_id', $school->id)->publiclyVisible())->find($offer->plan_id) : null;
                    if (! $plan) {
                        $results[] = [...$identity, 'status' => 'pending', 'reason' => $offer ? 'Plano indisponível.' : 'Oferta não vinculada.'];

                        continue;
                    }
                    $planId = $plan->id;
                    $courseId = $plan->course_id;
                }
                try {
                    [$enrollment, $newPassword, $created] = $this->store($school, array_replace($data, [
                        'external_product_id' => $product, 'external_offer_id' => $code, 'source' => $source, 'external_reference' => $reference, 'plan_id' => $planId, 'course_id' => $courseId,
                    ]), webhook: $current);
                } catch (ValidationException $exception) {
                    $results[] = [...$identity, 'status' => 'pending', 'reason' => $exception->validator->errors()->first()];

                    continue;
                }
                $results[] = [...$identity, 'enrollment_id' => $enrollment->id, 'status' => $enrollment->status, 'created' => $created];
                if ($created) {
                    $createdEnrollments[] = $enrollment;
                    $password ??= $newPassword;
                } elseif ($purchase->notice_enrollment_id === null) {
                    $purchase->notice_enrollment_id = $enrollment->id;
                }
            }
            if ($createdEnrollments !== []) {
                $ids = array_map(fn (Enrollment $enrollment): int => $enrollment->id, $createdEnrollments);
                $notice = $school->partner_since || $purchase->notice_enrollment_id === null ? $createdEnrollments[0] : null;
                foreach ($createdEnrollments as $enrollment) {
                    $delivery = $enrollment->delivery;
                    foreach ($delivery as &$attempt) {
                        $attempt['enrollment_ids'] = $ids;
                        if ($enrollment !== $notice) {
                            $attempt['status'] = 'skipped';
                            $attempt['grouped_into'] = $purchase->notice_enrollment_id ?? $notice->id;
                            unset($attempt['payload'], $attempt['next_attempt_at']);
                        }
                    }
                    unset($attempt);
                    $enrollment->forceFill(['delivery' => $delivery])->save();
                }
                if ($notice) {
                    $this->chaitDelivery->prepare($notice, $school, $password);
                    $this->dispatch($notice, $password);
                    $purchase->notice_enrollment_id = $notice->id;
                }
            }
            $pending = count(array_filter($results, fn (array $result): bool => $result['status'] === 'pending'));
            $status = $pending === 0 ? 'complete' : ($pending === count($results) ? 'pending' : 'partial');
            $purchase->forceFill(['data' => $data, 'results' => $results, 'status' => $status])->save();
            Log::info('Compra processada por webhook', ['school_id' => $school->id, 'webhook_id' => $current->id,
                'purchase_id' => $purchase->id, 'status' => $status, 'pending' => $pending]);
            $first = collect($results)->firstWhere('enrollment_id');

            return ['purchase_id' => $purchase->id, 'status' => count($results) === 1 && $pending === 0 ? $results[0]['status'] : $status,
                'processing_status' => $status, 'created' => $createdEnrollments !== [], 'results' => $results, 'enrollment_id' => $first['enrollment_id'] ?? null];
        }, 3);
    }

    /** @return array{0: Enrollment, 1: ?string, 2: bool} */
    private function store(School $school, array $input, ?Lead $contact = null, #[SensitiveParameter] ?string $tokenHash = null, ?EnrollmentWebhook $webhook = null): array
    {
        $data = Validator::make($input, [
            'name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255',
            'whatsapp' => 'required|string|max:40', 'course_id' => 'required|integer', 'plan_id' => 'required|integer',
            ...($tokenHash === null && $webhook === null ? ['command_id' => 'nullable|string|max:64'] : []),
            ...($tokenHash !== null || $webhook !== null ? [
                'source' => ['required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/', Rule::notIn(['manual'])],
                'external_reference' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            ] : []),
            ...($webhook !== null ? ['external_offer_id' => 'required|string|max:255', 'external_product_id' => 'nullable|string|max:255'] : []),
        ])->validate();
        $whatsapp = $this->access->whatsapp($data['whatsapp']);
        $email = Str::lower(trim($data['email']));
        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Informe o nome do aluno.']);
        }

        $source = $data['source'] ?? 'manual';
        $reference = isset($data['external_reference']) ? Str::lower(trim($data['external_reference'])) : null;
        $commandId = $source === 'manual' ? ($data['command_id'] ?? null) : null;
        $fingerprint = $reference === null && $commandId === null ? null : hash_hmac('sha256', json_encode([
            $source, $reference ?? $commandId, $name, $email, $whatsapp, (int) $data['course_id'], (int) $data['plan_id'],
            ...($webhook !== null ? [$data['external_offer_id']] : []),
            ...($webhook !== null && isset($data['external_product_id']) ? [$data['external_product_id']] : []),
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($school, $data, $name, $email, $whatsapp, $contact, $tokenHash, $source, $reference, $fingerprint, $webhook, $commandId): array {
            $schoolQuery = School::whereKey($school->id)->where('status', 'active');
            if (DB::getDriverName() === 'sqlite') {
                // SQLite ignores row locks, so obtain the write lock before reading the reference.
                $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
            }
            $currentSchool = $schoolQuery->lockForUpdate()->first();
            if ($tokenHash !== null) {
                abort_unless($currentSchool && hash_equals((string) $currentSchool->enrollment_api_token_hash, $tokenHash), 401, 'Token inválido.');
            }
            if ($tokenHash !== null || $webhook !== null) {
                $existing = Enrollment::where('school_id', $school->id)->where('source', $source)
                    ->where('external_reference', $reference)->lockForUpdate()->first();
                if ($existing) {
                    abort_unless(hash_equals((string) $existing->external_payload_hash, $fingerprint), 409, 'Referência já utilizada com dados diferentes.');

                    return [$existing, null, false];
                }
            }
            abort_unless($currentSchool, 404);
            if ($commandId !== null) {
                $existing = Enrollment::where('school_id', $school->id)->where('command_id', $commandId)->lockForUpdate()->first();
                if ($existing) {
                    abort_unless(hash_equals((string) $existing->external_payload_hash, $fingerprint), 409, 'Comando já utilizado com dados diferentes.');

                    return [$existing, null, false];
                }
            }
            $course = Course::where('school_id', $school->id)->publiclyVisible()->whereKey($data['course_id'])->lockForUpdate()->first();
            $plan = $course ? Plan::where('school_id', $school->id)->where('course_id', $course->id)
                ->where('status', 'active')->whereKey($data['plan_id'])->sharedLock()->first() : null;
            if (! $plan || ($plan->checkout_mode === 'pix' && ($webhook || $tokenHash !== null))) {
                abort_if($tokenHash !== null, 404, 'Curso ou plano indisponível.');
                throw ValidationException::withMessages(['plan_id' => 'Selecione um plano ativo de um curso publicado desta escola.']);
            }

            $course->setRelation('school', $currentSchool);
            $plan->setRelation('course', $course);
            if (! app(LicensedCourseComposition::class)->planEligible($plan, true)) {
                throw ValidationException::withMessages(['plan_id' => 'O plano precisa incluir conteúdo pago licenciado do EduFlow.']);
            }
            $licensed = $course->isLicensed();
            if ($licensed && ! app(LicensingSettings::class)->allowsNewLicensedEnrollments()) {
                throw ValidationException::withMessages(['plan_id' => 'Novas matrículas licenciadas estão temporariamente bloqueadas.']);
            }
            $platform = app(PartnerPlatform::class);
            if ($platform->missingSupport($currentSchool)) {
                throw ValidationException::withMessages(['plan_id' => 'Cadastre o WhatsApp de suporte da escola antes de matricular.']);
            }
            if ($licensed && $source === 'manual' && ! $currentSchool->requiresIntegrationAccess() && ! $platform->enrollmentDeliveryReady($currentSchool)) {
                throw ValidationException::withMessages(['plan_id' => 'Configure o e-mail ou o Chait da sua escola antes de matricular.']);
            }

            $leads = Lead::where('school_id', $school->id)->where(fn ($query) => $query
                ->where('email', $email)->orWhere('whatsapp_normalized', $whatsapp))->orderBy('id')->lockForUpdate()->get();
            $lead = $leads->first();
            if ($leads->count() > 1 || ($lead && ($lead->whatsapp_normalized !== $whatsapp || ($lead->email !== null && $lead->email !== $email)))) {
                throw ValidationException::withMessages(['email' => 'O e-mail e o WhatsApp estão vinculados a dados diferentes. Revise o contato.']);
            }
            if ($contact && $lead?->id !== $contact->id) {
                throw ValidationException::withMessages(['whatsapp' => 'Informe os dados de contato deste aluno.']);
            }
            $lead ??= Lead::query()->createOrFirst(
                ['school_id' => $school->id, 'whatsapp_normalized' => $whatsapp],
                ['name' => $name, 'commercial_contact_allowed' => false],
            );
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $identity = Lead::where('school_id', $school->id)->where('email', $email)->whereKeyNot($lead->id)->exists();
            if ($identity || ($lead->email !== null && $lead->email !== $email)) {
                throw ValidationException::withMessages(['email' => 'O e-mail e o WhatsApp estão vinculados a dados diferentes. Revise o contato.']);
            }

            if ($licensed && Enrollment::where('school_id', $school->id)->where('lead_id', $lead->id)->where('plan_id', $plan->id)->whereIn('status', ['active', 'revoked'])->exists()) {
                if ($currentSchool->partner_since && $webhook) {
                    throw ValidationException::withMessages(['plan_id' => 'Conferir matrícula existente. Confirme se a referência pertence à mesma compra.']);
                }
                throw ValidationException::withMessages(['plan_id' => 'Já existe uma matrícula para este aluno e plano. Confira a concessão anterior.']);
            }
            if ($reference === null) {
                $this->ensureAvailable($school, $lead->id, $plan->id);
            }
            $lead->email = $email;
            $password = null;
            if ($lead->password === null) {
                if ($source === 'manual') {
                    $password = Str::password(16, symbols: false);
                    $lead->forceFill(['password' => $password, 'must_change_password' => false,
                        'temporary_password_expires_at' => null, 'password_reset_challenge' => null]);
                } elseif ($platform->usesSupport($currentSchool)) {
                    $lead->forceFill(['password' => Hash::make(Str::random(48)), 'must_change_password' => true, 'temporary_password_expires_at' => null]);
                } else {
                    $password = $this->temporaryPassword($lead);
                }
            }
            $lead->save();

            $enrollment = new Enrollment;
            $enrollment->forceFill([
                'school_id' => $school->id, 'lead_id' => $lead->id, 'course_id' => $course->id, 'plan_id' => $plan->id,
                'source' => $source, 'external_reference' => $reference, 'external_payload_hash' => $licensed || $reference !== null ? $fingerprint : null,
                'delivery' => $this->pendingDelivery($currentSchool, $lead),
                ...($licensed && $source === 'manual' ? ['command_id' => $commandId ?? (string) Str::ulid()] : []),
                ...($webhook !== null ? ['enrollment_webhook_id' => $webhook->id, 'external_product_id' => $data['external_product_id'] ?? null, 'external_offer_id' => $data['external_offer_id']] : []),
            ])->save();

            if ($licensed) {
                app(CreditLedger::class)->consume($enrollment);
            }
            if ($source === 'manual') {
                $enrollment->setRelation('lead', $lead)->setRelation('course', $course)->setRelation('plan', $plan);
            }
            if ($webhook === null) {
                $this->chaitDelivery->prepare($enrollment, $currentSchool, $password);
            }

            return [$enrollment, $password, true];
        }, 3);
    }

    public function delete(User $admin, Enrollment $enrollment): void
    {
        $school = $this->school($admin);
        DB::transaction(function () use ($school, $enrollment): void {
            $current = $this->locked($school, $enrollment);
            if ($current->course->isLicensed()) {
                throw ValidationException::withMessages(['enrollment' => 'Cancele a matrícula para preservar seu histórico.']);
            }
            IssuedCertificate::where('enrollment_id', $current->id)->delete();
            EnrollmentWebhookPurchase::where('notice_enrollment_id', $current->id)->delete();
            $current->delete();
        }, 3);
        $this->audit($admin, $enrollment, 'deleted');
    }

    public function cancel(User $admin, Enrollment $enrollment, string $reason, ?string $previewHash = null): array
    {
        $school = $this->school($admin);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:500'])->validate();

        return DB::transaction(function () use ($admin, $school, $enrollment, $reason, $previewHash): array {
            $current = $this->locked($school, $enrollment);
            abort_unless($current->course->isLicensed(), 422);
            if ($current->status !== 'cancelled') {
                if ($previewHash !== null && ! hash_equals($previewHash, hash('sha256', json_encode(app(CreditLedger::class)->recoveryPreview($current), JSON_THROW_ON_ERROR)))) {
                    throw ValidationException::withMessages(['enrollment' => 'O efeito da recuperação mudou. Confira novamente antes de cancelar.']);
                }
                $current->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $admin->id, 'cancellation_reason' => $reason, 'delivery' => $this->cancelPending($current->delivery ?? [])])->save();
            }
            $results = app(CreditLedger::class)->recover($current);

            return $results;
        }, 3);
    }

    public function changeStatus(User $admin, Enrollment $enrollment, bool $active): void
    {
        $school = $this->school($admin);
        $changed = DB::transaction(function () use ($school, $enrollment, $active): bool {
            $current = $this->locked($school, $enrollment);
            abort_if($current->status === 'cancelled', 422, 'Uma matrícula cancelada é definitiva.');
            $status = $active ? 'active' : 'revoked';
            if ($current->status === $status) {
                return false;
            }
            if ($active) {
                abort_unless($current->source === 'manual', 403);
                $this->ensureAvailable($school, $current->lead_id, $current->plan_id);
            }
            $current->forceFill(['status' => $status, 'revoked_at' => $active ? null : now(), 'delivery' => $this->cancelPending($current->delivery ?? [])])->save();

            return true;
        }, 3);
        if ($changed) {
            $this->audit($admin, $enrollment, $active ? 'reactivated' : 'revoked');
        }
    }

    /** @param list<string> $channels */
    public function resendAccess(User $admin, Enrollment $enrollment, array $channels, bool $generateNewPassword = false): void
    {
        $school = $this->school($admin);
        $channels = Validator::make(['channels' => $channels], [
            'channels' => 'required|array|min:1',
            'channels.*' => ['required', 'string', 'distinct', Rule::in(['email', 'chait'])],
        ])->validate()['channels'];

        DB::transaction(function () use ($admin, $school, $enrollment, $channels, $generateNewPassword): void {
            $current = $this->locked($school, $enrollment);
            $lead = Lead::where('school_id', $school->id)->lockForUpdate()->findOrFail($current->lead_id);
            $available = self::availableChannels($school, $lead);
            if (array_diff($channels, $available)) {
                throw ValidationException::withMessages(['channels' => 'Selecione apenas canais disponíveis para este aluno.']);
            }

            $enrollments = $lead->enrollments()->where('school_id', $school->id)->lockForUpdate()->get();
            foreach ($enrollments as $existing) {
                foreach ($existing->delivery ?? [] as $attempt) {
                    if (isset($attempt['requested_at']) && Carbon::parse($attempt['requested_at'])->gt(now()->subMinute())) {
                        throw ValidationException::withMessages(['enrollment' => 'Aguarde um minuto antes de reenviar o acesso deste aluno.']);
                    }
                    if (in_array($attempt['status'] ?? null, ['pending', 'sending'], true)) {
                        throw ValidationException::withMessages(['enrollment' => 'Já existe um envio pendente para este acesso. Aguarde a conclusão.']);
                    }
                }
            }

            $this->resend($admin, $current, $channels, $generateNewPassword);
            $delivery = $current->fresh()->delivery;
            foreach ($channels as $channel) {
                $delivery[$channel]['requested_at'] = now()->toIso8601String();
                $delivery[$channel]['requested_by'] = $admin->id;
            }
            $current->forceFill(['delivery' => $delivery])->save();
            Log::info('Reenvio de acesso solicitado', [
                'school_id' => $school->id, 'enrollment_id' => $current->id, 'user_id' => $admin->id, 'channels' => $channels,
                'generated_new_password' => $generateNewPassword,
            ]);
        }, 3);
    }

    /** @return list<string> */
    public static function availableChannels(School $school, Lead $lead): array
    {
        return array_values(array_filter(['email', 'chait'], fn (string $channel): bool => $channel === 'email'
            ? app(PartnerPlatform::class)->emailReady($school) && filled($lead->email)
            : app(PartnerPlatform::class)->chaitReady($school) && filled($lead->whatsapp_normalized)));
    }

    /** @param list<string> $channels */
    public function resend(User $admin, Enrollment $enrollment, array $channels = ['email', 'chait'], bool $generateNewPassword = false): void
    {
        $school = $this->school($admin);
        [$current, $password] = DB::transaction(function () use ($school, $enrollment, $channels, $generateNewPassword): array {
            $current = $this->locked($school, $enrollment);
            $lead = Lead::where('school_id', $school->id)->whereKey($current->lead_id)->lockForUpdate()->firstOrFail();
            if (app(PartnerPlatform::class)->usesSupport($school)) {
                throw ValidationException::withMessages(['channels' => 'Use o WhatsApp de suporte para entregar o código de acesso.']);
            }
            if ($current->status !== 'active' || ! $lead->password) {
                throw ValidationException::withMessages(['enrollment' => 'Esta ação não está disponível para a matrícula e a credencial atuais.']);
            }
            $password = null;
            if ($generateNewPassword) {
                $password = $this->temporaryPassword($lead);
                $lead->save();
            }
            $pending = array_intersect_key($this->pendingDelivery($school, $lead), array_flip($channels));
            $current->forceFill(['delivery' => array_replace($current->delivery ?? [], $pending)])->save();
            if (in_array('chait', $channels, true)) {
                $this->chaitDelivery->prepare($current, $school, $password);
            }

            return [$current, $password];
        }, 3);

        $this->audit($admin, $current, $generateNewPassword ? 'access_reissued' : 'access_resent');
        $this->dispatch($current, $password, $channels);
    }

    private function school(User $admin): School
    {
        $school = $this->context->requireCurrent();
        abort_unless($school->status === 'active' && $admin->canManageSchool($school->id), 403);

        return $school;
    }

    private function locked(School $school, Enrollment $enrollment): Enrollment
    {
        $schoolQuery = School::whereKey($school->id)->where('status', 'active');
        if (DB::getDriverName() === 'sqlite') {
            $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
        }
        $schoolQuery->lockForUpdate()->firstOrFail();

        return Enrollment::where('school_id', $school->id)->lockForUpdate()->findOrFail($enrollment->id);
    }

    private function ensureAvailable(School $school, int $leadId, int $planId): void
    {
        if (Enrollment::where('school_id', $school->id)->where('lead_id', $leadId)->where('plan_id', $planId)
            ->where('source', 'manual')->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['plan_id' => 'Já existe uma matrícula manual ativa para este plano.']);
        }
    }

    private function temporaryPassword(Lead $lead): string
    {
        do {
            $password = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while ($lead->password !== null && Hash::check($password, $lead->password));
        $lead->forceFill([
            'password' => Hash::make($password), 'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDay(), 'password_reset_challenge' => null,
        ]);

        return $password;
    }

    private function pendingDelivery(School $school, Lead $lead): array
    {
        $channels = $school->requiresIntegrationAccess() ? self::availableChannels($school, $lead) : ['email', 'chait'];
        $delivery = [];
        foreach (['email', 'chait'] as $channel) {
            $delivery[$channel] = ['id' => (string) Str::ulid(), 'status' => in_array($channel, $channels, true) ? 'pending' : 'skipped'];
        }

        return $delivery;
    }

    private function cancelPending(array $delivery): array
    {
        foreach ($delivery as &$channel) {
            if (in_array($channel['status'], ['pending', 'sending'], true)) {
                $channel['status'] = 'skipped';
                unset($channel['payload'], $channel['lease'], $channel['next_attempt_at']);
            }
        }

        return $delivery;
    }

    /** @param list<string> $channels */
    private function dispatch(Enrollment $enrollment, #[SensitiveParameter] ?string $password, array $channels = ['email', 'chait']): void
    {
        DB::afterCommit(function () use ($enrollment, $password, $channels): void {
            foreach (array_intersect_key($enrollment->delivery, array_flip($channels)) as $channel => $notification) {
                if ($notification['status'] !== 'pending') {
                    continue;
                }
                try {
                    SendEnrollmentNotice::dispatch($enrollment->id, $channel, $notification['id'], $channel === 'chait' ? null : $password);
                } catch (Throwable) {
                    Log::warning('Falha ao agendar envio de matrícula', ['enrollment_id' => $enrollment->id, 'channel' => $channel]);
                    if ($channel !== 'chait') {
                        SendEnrollmentNotice::recordStatus($enrollment->id, $channel, $notification['id'], 'pending', 'failed');
                    } else {
                        SendEnrollmentNotice::recordStatus($enrollment->id, $channel, $notification['id'], 'pending', 'pending', 'queue_unavailable');
                    }
                }
            }
        });
    }

    private function audit(User $admin, Enrollment $enrollment, string $action): void
    {
        Log::info('Operação de matrícula no painel', [
            'school_id' => $enrollment->school_id, 'enrollment_id' => $enrollment->id, 'user_id' => $admin->id, 'action' => $action,
        ]);
    }
}
