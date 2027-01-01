<?php

namespace App\Services;

use App\Exceptions\ChaitDeliveryException;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Enrollment;
use App\Models\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class EnrollmentChaitDelivery
{
    public function prepare(Enrollment $enrollment, School $school, #[SensitiveParameter] ?string $password): void
    {
        if (($enrollment->delivery['chait']['status'] ?? null) !== 'pending') {
            return;
        }
        $enrollment->loadMissing(['lead', 'course', 'plan']);
        $lead = $enrollment->lead;
        $delivery = $enrollment->delivery;
        $payload = [
            'event' => $password === null ? 'student.enrollment_added' : 'student.enrolled',
            'event_id' => $delivery['chait']['id'], 'school' => $school->name, 'student_id' => $lead->id,
            'name' => $lead->name, 'email' => $lead->email, 'whatsapp' => $lead->whatsapp_normalized,
            'course' => $enrollment->course->title, 'plan' => $enrollment->plan->name,
            'login_url' => rtrim(config('app.url'), '/').route('student.login', $school->slug, absolute: false),
        ];
        if (isset($delivery['chait']['enrollment_ids'])) {
            $payload['courses'] = $enrollment->noticeEnrollments()->map(fn (Enrollment $item): array => [
                'enrollment_id' => $item->id, 'course' => $item->course->title, 'plan' => $item->plan->name,
            ])->all();
        }
        if ($password !== null) {
            $payload[$lead->must_change_password ? 'temporary_password' : 'initial_password'] = $password;
        } else {
            $payload['recovery_url'] = rtrim(config('app.url'), '/').route('student.recover', $school->slug, absolute: false);
            $payload['access_instructions'] = 'Use sua senha atual. Se precisar, recupere seu acesso pelo link de recuperação.';
        }
        $delivery['chait'] += [
            'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'expires_at' => (isset($payload['temporary_password']) ? $lead->temporary_password_expires_at : now()->addDay())->toIso8601String(),
            'attempts' => 0, 'next_attempt_at' => now()->toIso8601String(),
        ];
        $enrollment->forceFill(['delivery' => $delivery])->save();
    }

    public function send(int $enrollmentId, string $eventId, SchoolIntegrationConnections $connections): void
    {
        $lease = (string) Str::ulid();
        $attempt = DB::transaction(function () use ($enrollmentId, $eventId, $lease): ?array {
            $enrollment = Enrollment::lockForUpdate()->find($enrollmentId);
            $delivery = $enrollment?->delivery ?? [];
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
            $enrollment->forceFill(['delivery' => $delivery])->save();

            return $attempt;
        }, 3);
        if ($attempt === null) {
            return;
        }

        $startedAt = hrtime(true);
        $result = ['status' => 'failed', 'reason' => 'internal_error'];
        try {
            $enrollment = Enrollment::with('lead')->findOrFail($enrollmentId);
            $school = School::whereKey($enrollment->school_id)->where('status', 'active')->first();
            $payload = isset($attempt['payload']) ? json_decode(Crypt::decryptString($attempt['payload']), true, flags: JSON_THROW_ON_ERROR) : null;
            $lead = $enrollment->lead;
            $password = $payload['initial_password'] ?? $payload['temporary_password'] ?? null;
            if (! $payload || ! $school || ! app(PartnerPlatform::class)->chaitReady($school) || $enrollment->status !== 'active'
                || $lead->school_id !== $school->id || Carbon::parse($attempt['expires_at'])->lte(now())
                || ($enrollment->delivery['chait']['id'] ?? null) !== $eventId
                || ($enrollment->delivery['chait']['status'] ?? null) !== 'sending'
                || ($password !== null && ($payload['whatsapp'] !== $lead->whatsapp_normalized
                    || isset($payload['temporary_password']) !== $lead->must_change_password
                    || ! $enrollment->canDeliverPassword($password)))) {
                $result = ['status' => 'skipped', 'reason' => 'access_unavailable'];
            } else {
                if (isset($payload['courses'])) {
                    $activeIds = $enrollment->noticeEnrollments()->modelKeys();
                    $payload['courses'] = array_values(array_filter($payload['courses'], fn (array $item): bool => in_array($item['enrollment_id'], $activeIds, true)));
                    if ($payload['courses'] === []) {
                        $this->finish($enrollmentId, $eventId, $lease, ['status' => 'skipped', 'reason' => 'access_unavailable']);

                        return;
                    }
                    $payload['course'] = $payload['courses'][0]['course'];
                    $payload['plan'] = $payload['courses'][0]['plan'];
                }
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
            Log::warning('Falha no envio de matrícula', ['enrollment_id' => $enrollmentId, 'channel' => 'chait', 'event_id' => $eventId]);
        }

        $this->finish($enrollmentId, $eventId, $lease, $result);
        Log::info('Resultado da notificação Chait', [
            'enrollment_id' => $enrollmentId, 'event_id' => $eventId, 'attempt' => $attempt['attempts'],
            'status' => $result['status'], 'reason' => $result['reason'] ?? null,
            'duration_ms' => (int) ((hrtime(true) - $startedAt) / 1_000_000),
        ]);
    }

    /** @param array{status: string, reason?: string, next_attempt_at?: string, receipt_id?: string} $result */
    private function finish(int $id, string $eventId, string $lease, array $result): void
    {
        DB::transaction(function () use ($id, $eventId, $lease, $result): void {
            $enrollment = Enrollment::lockForUpdate()->find($id);
            $delivery = $enrollment?->delivery ?? [];
            if (($delivery['chait']['id'] ?? null) !== $eventId || ($delivery['chait']['lease'] ?? null) !== $lease
                || $delivery['chait']['status'] !== 'sending') {
                return;
            }
            $delivery['chait'] = array_replace($delivery['chait'], $result, ['updated_at' => now()->toIso8601String()]);
            unset($delivery['chait']['lease']);
            if ($result['status'] !== 'pending') {
                unset($delivery['chait']['payload'], $delivery['chait']['next_attempt_at']);
            }
            $enrollment->forceFill(['delivery' => $delivery])->save();
        }, 3);
    }

    public function reconcile(Enrollment $enrollment): void
    {
        DB::transaction(function () use ($enrollment): void {
            $current = Enrollment::lockForUpdate()->find($enrollment->id);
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
                    SendEnrollmentNotice::dispatch($current->id, 'chait', $attempt['id'], null);
                } catch (Throwable) {
                    Log::warning('Falha ao agendar envio de matrícula', ['enrollment_id' => $current->id, 'channel' => 'chait', 'event_id' => $attempt['id']]);
                }
            });
        }, 3);
    }
}
