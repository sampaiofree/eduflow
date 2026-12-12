<?php

namespace App\Jobs;

use App\Models\Enrollment;
use App\Models\School;
use App\Services\EnrollmentChaitDelivery;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

class SendEnrollmentNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $enrollmentId, public string $channel, public string $eventId, #[SensitiveParameter] private ?string $password) {}

    public function handle(SchoolIntegrationConnections $connections): void
    {
        if ($this->channel === 'chait' && isset(Enrollment::find($this->enrollmentId)?->delivery['chait']['expires_at'])) {
            app(EnrollmentChaitDelivery::class)->send($this->enrollmentId, $this->eventId, $connections);

            return;
        }

        if (! self::recordStatus($this->enrollmentId, $this->channel, $this->eventId, 'pending', 'sending')) {
            return;
        }

        try {
            $status = $this->send($connections);
        } catch (Throwable) {
            $status = 'failed';
            Log::warning('Falha no envio de matrícula', ['enrollment_id' => $this->enrollmentId, 'channel' => $this->channel]);
        }

        self::recordStatus($this->enrollmentId, $this->channel, $this->eventId, 'sending', $status);
    }

    private function send(SchoolIntegrationConnections $connections): string
    {
        $enrollment = Enrollment::with(['lead', 'course', 'plan'])->findOrFail($this->enrollmentId);
        $school = School::whereKey($enrollment->school_id)->where('status', 'active')->first();
        $lead = $enrollment->lead;
        if (! $school || $enrollment->status !== 'active' || $lead->school_id !== $school->id
            || ($enrollment->delivery[$this->channel]['id'] ?? null) !== $this->eventId) {
            return 'skipped';
        }
        if ($this->password !== null && (! $lead->must_change_password || ! $lead->temporary_password_expires_at?->isFuture()
            || ! Hash::check($this->password, (string) $lead->password))) {
            return 'skipped';
        }

        $loginUrl = rtrim(config('app.url'), '/').route('student.login', $school->slug, absolute: false);
        if ($this->channel === 'email') {
            if (! $school->smtp_enabled || ! $lead->email) {
                return 'skipped';
            }
            $body = "Matrícula confirmada em {$enrollment->course->title}, plano {$enrollment->plan->name}.\n\nAcesse: {$loginUrl}";
            if ($this->password !== null) {
                $body .= "\nSenha temporária: {$this->password}\nEla expira em 24 horas e deve ser alterada no primeiro acesso.";
            } else {
                $body .= "\nUse sua senha atual.";
            }
            $body .= "\nSe precisar, recupere seu acesso em: ".rtrim(config('app.url'), '/').route('student.recover', $school->slug, absolute: false);
            $connections->sendEmail($school, $lead->email, 'Matrícula confirmada', $body);
        } elseif ($this->channel === 'chait' && $school->chait_enabled) {
            $payload = [
                'event' => $this->password === null ? 'student.enrollment_added' : 'student.enrolled',
                'event_id' => $this->eventId, 'school' => $school->name, 'student_id' => $lead->id,
                'name' => $lead->name, 'email' => $lead->email, 'whatsapp' => $lead->whatsapp_normalized,
                'course' => $enrollment->course->title, 'plan' => $enrollment->plan->name, 'login_url' => $loginUrl,
            ];
            if ($this->password !== null) {
                $payload['temporary_password'] = $this->password;
            } else {
                $payload['recovery_url'] = rtrim(config('app.url'), '/').route('student.recover', $school->slug, absolute: false);
                $payload['access_instructions'] = 'Use sua senha atual. Se precisar, recupere seu acesso pelo link de recuperação.';
            }

            return $connections->sendChait($school, $payload)['status'] ?? 'accepted';
        } else {
            return 'skipped';
        }

        return 'accepted';
    }

    public function failed(?Throwable $exception): void
    {
        self::recordStatus($this->enrollmentId, $this->channel, $this->eventId, 'pending', 'failed');
        self::recordStatus($this->enrollmentId, $this->channel, $this->eventId, 'sending', $this->channel === 'chait' ? 'attention' : 'failed');
    }

    public static function recordStatus(int $id, string $channel, string $eventId, string $from, string $to, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($id, $channel, $eventId, $from, $to, $reason): bool {
            $enrollment = Enrollment::lockForUpdate()->find($id);
            $delivery = $enrollment?->delivery ?? [];
            $attempt = $delivery[$channel] ?? null;
            if (! $attempt || $attempt['id'] !== $eventId || $attempt['status'] !== $from) {
                return false;
            }
            $delivery[$channel]['status'] = $to;
            $delivery[$channel]['updated_at'] = now()->toIso8601String();
            if ($reason !== null) {
                $delivery[$channel]['reason'] = $reason;
            }
            if (in_array($to, ['accepted', 'failed', 'skipped', 'attention'], true)) {
                unset($delivery[$channel]['payload'], $delivery[$channel]['lease'], $delivery[$channel]['next_attempt_at']);
            }
            $enrollment->forceFill(['delivery' => $delivery])->save();

            return true;
        }, 3);
    }
}
