<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class StudentRecovery
{
    public function forSupport(Lead $lead): string
    {
        Gate::authorize('view', $lead);
        $school = app(SchoolContext::class)->requireCurrent();
        abort_unless($school->status === 'active' && $school->supportWhatsapp() && app(PartnerPlatform::class)->usesSupport($school), 403);

        return DB::transaction(function () use ($school, $lead): string {
            $current = Lead::where('school_id', $school->id)->whereNotNull('password')->lockForUpdate()->findOrFail($lead->id);
            abort_unless($current->enrollments()->where('school_id', $school->id)->where('status', 'active')->exists(), 403);
            $code = $this->issue($current, (string) Str::ulid());
            if (! $code) {
                throw ValidationException::withMessages(['code' => 'Aguarde um minuto antes de gerar outro código para este aluno.']);
            }
            Log::info('Código de acesso gerado pelo suporte', ['school_id' => $school->id, 'lead_id' => $lead->id, 'user_id' => auth()->id()]);

            return $code;
        }, 3);
    }

    public function issue(Lead $lead, string $id): ?string
    {
        $previous = $lead->password_reset_challenge;
        if (($previous['issued'] ?? 0) > now()->subMinute()->timestamp) {
            return null;
        }
        do {
            $code = sprintf('%06d', random_int(0, 999999));
        } while ($previous && hash_equals($previous['digest'], $this->digest($lead, $previous['id'], $code)));

        $lead->forceFill(['password_reset_challenge' => [
            'id' => $id,
            'digest' => $this->digest($lead, $id, $code),
            'issued' => now()->timestamp,
            'expires' => now()->addMinutes(10)->timestamp,
            'attempts' => 0,
        ]])->save();

        return $code;
    }

    public function digest(Lead $lead, string $id, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', "student-recovery:{$lead->school_id}:{$lead->id}:{$id}:{$code}", config('app.key'));
    }
}
