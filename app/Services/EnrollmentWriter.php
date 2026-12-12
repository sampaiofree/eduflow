<?php

namespace App\Services;

use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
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
        [$enrollment, $password] = $this->store($this->school($admin), $input, $contact);
        $this->audit($admin, $enrollment, 'created');
        $this->dispatch($enrollment, $password);

        return $enrollment;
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

    /** @return array{0: Enrollment, 1: bool} */
    public function createFromWebhook(EnrollmentWebhook $webhook, #[SensitiveParameter] string $keyHash, #[SensitiveParameter] string $json): array
    {
        return DB::transaction(function () use ($webhook, $keyHash, $json): array {
            $schoolQuery = School::whereKey($webhook->school_id)->where('status', 'active');
            if (DB::getDriverName() === 'sqlite') {
                $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
            }
            $school = $schoolQuery->lockForUpdate()->first();
            $current = EnrollmentWebhook::where('school_id', $webhook->school_id)->lockForUpdate()->find($webhook->id);
            abort_unless($school && $current && hash_equals($current->key_hash, $keyHash), 401, 'Credencial inválida.');
            abort_unless($current->enabled && ! $current->isTesting(), 422, 'Integração desativada.');
            $data = app(EnrollmentWebhookPayload::class)->interpret($json, $current->mapping ?? []);
            $source = 'payment_webhook_'.$current->id;
            $reference = isset($data['external_reference'])
                ? 'tx_v1_'.hash('sha256', $data['external_reference'])
                : 'offer_v1_'.hash('sha256', json_encode([$data['external_offer_id'], $this->access->whatsapp($data['whatsapp'])], JSON_THROW_ON_ERROR));
            $existing = Enrollment::where('school_id', $school->id)->where('source', $source)->where('external_reference', $reference)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->external_offer_id === $data['external_offer_id'], 409, 'Referência já utilizada com outra oferta.');
                $planId = $existing->plan_id;
                $courseId = $existing->course_id;
            } else {
                $offer = PaymentOfferMapping::where('school_id', $school->id)->where('external_offer_id', $data['external_offer_id'])->sharedLock()->first();
                if (! $offer) {
                    throw ValidationException::withMessages(['external_offer_id' => 'Oferta não vinculada.']);
                }
                $plan = Plan::where('school_id', $school->id)->find($offer->plan_id);
                abort_unless($plan, 422, 'Plano indisponível.');
                $planId = $plan->id;
                $courseId = $plan->course_id;
            }
            [$enrollment, $password, $created] = $this->store($school, array_replace($data, [
                'source' => $source, 'external_reference' => $reference, 'plan_id' => $planId, 'course_id' => $courseId,
            ]), webhook: $current);
            if ($created) {
                Log::info('Matrícula criada por webhook', ['school_id' => $school->id, 'webhook_id' => $current->id, 'enrollment_id' => $enrollment->id]);
                $this->dispatch($enrollment, $password);
            }

            return [$enrollment, $created];
        }, 3);
    }

    /** @return array{0: Enrollment, 1: ?string, 2: bool} */
    private function store(School $school, array $input, ?Lead $contact = null, #[SensitiveParameter] ?string $tokenHash = null, ?EnrollmentWebhook $webhook = null): array
    {
        $data = Validator::make($input, [
            'name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255',
            'whatsapp' => 'required|string|max:40', 'course_id' => 'required|integer', 'plan_id' => 'required|integer',
            ...($tokenHash !== null || $webhook !== null ? [
                'source' => ['required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/', Rule::notIn(['manual'])],
                'external_reference' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            ] : []),
            ...($webhook !== null ? ['external_offer_id' => 'required|string|max:255'] : []),
        ])->validate();
        $whatsapp = $this->access->whatsapp($data['whatsapp']);
        $email = Str::lower(trim($data['email']));
        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Informe o nome do aluno.']);
        }

        $source = $data['source'] ?? 'manual';
        $reference = isset($data['external_reference']) ? Str::lower(trim($data['external_reference'])) : null;
        $fingerprint = $reference === null ? null : hash_hmac('sha256', json_encode([
            $source, $reference, $name, $email, $whatsapp, (int) $data['course_id'], (int) $data['plan_id'],
            ...($webhook !== null ? [$data['external_offer_id']] : []),
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($school, $data, $name, $email, $whatsapp, $contact, $tokenHash, $source, $reference, $fingerprint, $webhook): array {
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
            $course = Course::where('school_id', $school->id)->publiclyVisible()->whereKey($data['course_id'])->sharedLock()->first();
            $plan = $course ? Plan::where('school_id', $school->id)->where('course_id', $course->id)
                ->where('status', 'active')->whereKey($data['plan_id'])->sharedLock()->first() : null;
            if (! $plan) {
                abort_if($tokenHash !== null, 404, 'Curso ou plano indisponível.');
                throw ValidationException::withMessages(['plan_id' => 'Selecione um plano ativo de um curso publicado desta escola.']);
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

            if ($reference === null) {
                $this->ensureAvailable($school, $lead->id, $plan->id);
            }
            $lead->email = $email;
            $password = $lead->password === null ? $this->temporaryPassword($lead) : null;
            $lead->save();

            $enrollment = new Enrollment;
            $enrollment->forceFill([
                'school_id' => $school->id, 'lead_id' => $lead->id, 'course_id' => $course->id, 'plan_id' => $plan->id,
                'source' => $source, 'external_reference' => $reference, 'external_payload_hash' => $fingerprint,
                'delivery' => $this->pendingDelivery(),
                ...($webhook !== null ? ['enrollment_webhook_id' => $webhook->id, 'external_offer_id' => $data['external_offer_id']] : []),
            ])->save();

            $this->chaitDelivery->prepare($enrollment, $currentSchool, $password);

            return [$enrollment, $password, true];
        }, 3);
    }

    public function changeStatus(User $admin, Enrollment $enrollment, bool $active): void
    {
        $school = $this->school($admin);
        $changed = DB::transaction(function () use ($school, $enrollment, $active): bool {
            $current = $this->locked($school, $enrollment);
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
            ? $school->smtp_enabled && filled($lead->email)
            : $school->chait_enabled && filled($lead->whatsapp_normalized)));
    }

    /** @param list<string> $channels */
    public function resend(User $admin, Enrollment $enrollment, array $channels = ['email', 'chait'], bool $generateNewPassword = false): void
    {
        $school = $this->school($admin);
        [$current, $password] = DB::transaction(function () use ($school, $enrollment, $channels, $generateNewPassword): array {
            $current = $this->locked($school, $enrollment);
            $lead = Lead::where('school_id', $school->id)->whereKey($current->lead_id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'active' || ! $lead->password) {
                throw ValidationException::withMessages(['enrollment' => 'Esta ação não está disponível para a matrícula e a credencial atuais.']);
            }
            $password = null;
            if ($generateNewPassword) {
                $password = $this->temporaryPassword($lead);
                $lead->save();
            }
            $pending = array_intersect_key($this->pendingDelivery(), array_flip($channels));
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

    private function pendingDelivery(): array
    {
        return [
            'email' => ['id' => (string) Str::ulid(), 'status' => 'pending'],
            'chait' => ['id' => (string) Str::ulid(), 'status' => 'pending'],
        ];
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
