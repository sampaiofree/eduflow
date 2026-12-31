<?php

namespace App\Services;

use App\Exceptions\ChaitDeliveryException;
use App\Jobs\SendLeadRegistration;
use App\Models\LeadCourseInterest;
use App\Models\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LeadRegistrationChaitDelivery
{
    public function prepare(LeadCourseInterest $interest, School $school): void
    {
        $interest->loadMissing(['lead', 'course']);
        $eventId = (string) Str::ulid();
        $payload = [
            'event' => 'lead.registered', 'event_id' => $eventId,
            'lead_id' => $interest->lead_id, 'school' => $school->name,
            'name' => $interest->lead->name, 'whatsapp' => $interest->lead->whatsapp_normalized,
            'course' => $interest->course->title,
            'course_url' => rtrim(config('app.url'), '/').route('public.course', ['school' => $school->slug, 'course' => $interest->course->slug], absolute: false),
        ];
        $interest->forceFill(['delivery' => ['chait' => [
            'id' => $eventId, 'status' => 'pending',
            'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'expires_at' => now()->addDay()->toIso8601String(), 'attempts' => 0,
            'next_attempt_at' => now()->toIso8601String(),
        ]]])->save();
        DB::afterCommit(function () use ($interest, $eventId): void {
            try {
                SendLeadRegistration::dispatch($interest->id, $eventId);
            } catch (Throwable) {
                Log::warning('Falha ao agendar inscrição gratuita', ['interest_id' => $interest->id, 'event_id' => $eventId]);
            }
        });
    }

    public function send(int $interestId, string $eventId, SchoolIntegrationConnections $connections): void
    {
        $lease = (string) Str::ulid();
        $attempt = DB::transaction(function () use ($interestId, $eventId, $lease): ?array {
            $interest = LeadCourseInterest::lockForUpdate()->find($interestId);
            $delivery = $interest?->delivery ?? [];
            $attempt = $delivery['chait'] ?? [];
            if (($attempt['id'] ?? null) !== $eventId || ($attempt['status'] ?? null) !== 'pending'
                || Carbon::parse($attempt['next_attempt_at'] ?? 'now')->isFuture()) {
                return null;
            }
            $attempt['status'] = 'sending';
            $attempt['lease'] = $lease;
            $attempt['updated_at'] = now()->toIso8601String();
            $attempt['attempts'] = ($attempt['attempts'] ?? 0) + 1;
            $delivery['chait'] = $attempt;
            $interest->forceFill(['delivery' => $delivery])->save();

            return $attempt;
        }, 3);
        if ($attempt === null) {
            return;
        }

        $startedAt = hrtime(true);
        $result = ['status' => 'failed', 'reason' => 'internal_error'];
        try {
            $interest = LeadCourseInterest::with('lead')->findOrFail($interestId);
            $school = School::whereKey($interest->school_id)->where('status', 'active')->first();
            $payload = isset($attempt['payload']) ? json_decode(Crypt::decryptString($attempt['payload']), true, flags: JSON_THROW_ON_ERROR) : null;
            $lead = $interest->lead;
            if (! $payload || ! $school || ! app(PartnerPlatform::class)->chaitReady($school) || ! $interest->registered_at || ! $lead->commercial_contact_allowed
                || $lead->school_id !== $school->id || Carbon::parse($attempt['expires_at'])->lte(now())
                || ($interest->delivery['chait']['id'] ?? null) !== $eventId
                || ($interest->delivery['chait']['status'] ?? null) !== 'sending'
            ) {
                $result = ['status' => 'skipped', 'reason' => 'access_unavailable'];
            } else {
                $result = $connections->sendChait($school, $payload) ?? ['status' => 'accepted'];
            }
        } catch (ChaitDeliveryException $exception) {
            $result = ['status' => 'failed', 'reason' => $exception->reason];
            if ($exception->transient && config('eduflow.integrations.chait_idempotency_confirmed') && $attempt['attempts'] < 4) {
                $delay = max([30, 120, 600][$attempt['attempts'] - 1] + random_int(0, 10), $exception->retryAfter);
                if (now()->addSeconds($delay)->lt(Carbon::parse($attempt['expires_at']))) {
                    $result += ['next_attempt_at' => now()->addSeconds($delay)->toIso8601String()];
                    $result['status'] = 'pending';
                } else {
                    $result['reason'] = 'retry_exceeds_expiry';
                }
            }
        } catch (ValidationException) {
            $result = ['status' => 'failed', 'reason' => 'invalid_configuration'];
        } catch (Throwable) {
            Log::warning('Falha no envio de inscrição gratuita', ['interest_id' => $interestId, 'channel' => 'chait', 'event_id' => $eventId]);
        }

        $this->finish($interestId, $eventId, $lease, $result);
        Log::info('Resultado da notificação Chait', [
            'interest_id' => $interestId, 'event_id' => $eventId, 'attempt' => $attempt['attempts'],
            'status' => $result['status'], 'reason' => $result['reason'] ?? null,
            'duration_ms' => (int) ((hrtime(true) - $startedAt) / 1_000_000),
        ]);
    }

    /** @param array{status: string, reason?: string, next_attempt_at?: string, receipt_id?: string} $result */
    private function finish(int $id, string $eventId, string $lease, array $result): void
    {
        DB::transaction(function () use ($id, $eventId, $lease, $result): void {
            $interest = LeadCourseInterest::lockForUpdate()->find($id);
            $delivery = $interest?->delivery ?? [];
            if (($delivery['chait']['id'] ?? null) !== $eventId || ($delivery['chait']['lease'] ?? null) !== $lease
                || $delivery['chait']['status'] !== 'sending') {
                return;
            }
            $delivery['chait'] = array_replace($delivery['chait'], $result, ['updated_at' => now()->toIso8601String()]);
            unset($delivery['chait']['lease']);
            if ($result['status'] !== 'pending') {
                unset($delivery['chait']['payload'], $delivery['chait']['next_attempt_at']);
            }
            $interest->forceFill(['delivery' => $delivery])->save();
        }, 3);
    }

    public function reconcile(LeadCourseInterest $interest): void
    {
        DB::transaction(function () use ($interest): void {
            $current = LeadCourseInterest::lockForUpdate()->find($interest->id);
            $delivery = $current?->delivery ?? [];
            $attempt = $delivery['chait'] ?? [];
            if (! in_array($attempt['status'] ?? null, ['pending', 'sending'], true)) {
                return;
            }
            if (($attempt['status'] === 'sending' && Carbon::parse($attempt['updated_at'] ?? $current->updated_at)->gt(now()->subMinutes(5)))) {
                return;
            }
            $expired = isset($attempt['expires_at']) && Carbon::parse($attempt['expires_at'])->lte(now());
            if ($expired || ! isset($attempt['payload']) || ($attempt['status'] === 'sending'
                && (! config('eduflow.integrations.chait_idempotency_confirmed') || ($attempt['attempts'] ?? 0) >= 4))) {
                $delivery['chait'] = array_replace($attempt, ['status' => 'failed', 'reason' => $expired ? 'expired' : 'confirmation_unknown', 'updated_at' => now()->toIso8601String()]);
                unset($delivery['chait']['payload'], $delivery['chait']['lease']);
                $current->forceFill(['delivery' => $delivery])->save();

                return;
            }
            if (Carbon::parse($attempt['next_attempt_at'] ?? 'now')->isFuture()) {
                return;
            }
            $delivery['chait']['status'] = 'pending';
            unset($delivery['chait']['lease']);
            $current->forceFill(['delivery' => $delivery])->save();
            DB::afterCommit(function () use ($current, $attempt): void {
                try {
                    SendLeadRegistration::dispatch($current->id, $attempt['id']);
                } catch (Throwable) {
                    Log::warning('Falha ao agendar envio de inscrição gratuita', ['interest_id' => $current->id, 'channel' => 'chait', 'event_id' => $attempt['id']]);
                }
            });
        }, 3);
    }
}
