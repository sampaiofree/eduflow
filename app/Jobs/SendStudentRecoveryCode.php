<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Models\School;
use App\Services\PartnerPlatform;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolTransactionalEmail;
use App\Services\StudentRecovery;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

class SendStudentRecoveryCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $schoolId,
        public int $leadId,
        public string $challengeId,
        public string $channel,
        #[SensitiveParameter] private string $code,
    ) {}

    public function handle(SchoolIntegrationConnections $connections): void
    {
        $school = School::whereKey($this->schoolId)->where('status', 'active')->first();
        $lead = Lead::whereKey($this->leadId)->where('school_id', $this->schoolId)->first();
        $challenge = $lead?->password_reset_challenge;
        if (! $school || ! $challenge || $challenge['id'] !== $this->challengeId || $challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= 5
            || ! hash_equals($challenge['digest'], app(StudentRecovery::class)->digest($lead, $this->challengeId, $this->code))) {
            return;
        }

        try {
            if ($this->channel === 'email' && app(PartnerPlatform::class)->emailReady($school) && $lead->email) {
                app(SchoolTransactionalEmail::class)->recovery($connections, $school, $lead->email, $this->code);
            }
            if ($this->channel === 'chait' && app(PartnerPlatform::class)->chaitReady($school)) {
                $connections->sendChait($school, [
                    'event' => 'student.password_reset',
                    'event_id' => $this->challengeId,
                    'whatsapp' => $lead->whatsapp_normalized,
                    'code' => $this->code,
                    'expires_in_minutes' => 10,
                ]);
            }
        } catch (Throwable) {
            Log::warning('Falha no envio do código de recuperação', ['school_id' => $this->schoolId, 'channel' => $this->channel]);
        }
    }
}
