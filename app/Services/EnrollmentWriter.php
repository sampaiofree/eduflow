<?php

namespace App\Services;

use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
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
    public function __construct(private SchoolContext $context, private CourseAccess $access) {}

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

    /** @return array{0: Enrollment, 1: ?string, 2: bool} */
    private function store(School $school, array $input, ?Lead $contact = null, #[SensitiveParameter] ?string $tokenHash = null): array
    {
        $data = Validator::make($input, [
            'name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255',
            'whatsapp' => 'required|string|max:40', 'course_id' => 'required|integer', 'plan_id' => 'required|integer',
            ...($tokenHash !== null ? [
                'source' => ['required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/', Rule::notIn(['manual'])],
                'external_reference' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            ] : []),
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
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($school, $data, $name, $email, $whatsapp, $contact, $tokenHash, $source, $reference, $fingerprint): array {
            $schoolQuery = School::whereKey($school->id)->where('status', 'active');
            if (DB::getDriverName() === 'sqlite') {
                // SQLite ignores row locks, so obtain the write lock before reading the reference.
                $schoolQuery->toBase()->update(['id' => DB::raw('id')]);
            }
            $currentSchool = $schoolQuery->lockForUpdate()->first();
            if ($tokenHash !== null) {
                abort_unless($currentSchool && hash_equals((string) $currentSchool->enrollment_api_token_hash, $tokenHash), 401, 'Token inválido.');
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
            ])->save();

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

    public function resend(User $admin, Enrollment $enrollment, bool $reissue): void
    {
        $school = $this->school($admin);
        [$current, $password] = DB::transaction(function () use ($school, $enrollment, $reissue): array {
            $current = $this->locked($school, $enrollment);
            $lead = Lead::where('school_id', $school->id)->whereKey($current->lead_id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'active' || $reissue !== (bool) $lead->must_change_password || ! $lead->password) {
                throw ValidationException::withMessages(['enrollment' => 'Esta ação não está disponível para a matrícula e a credencial atuais.']);
            }
            $password = $reissue ? $this->temporaryPassword($lead) : null;
            if ($reissue) {
                $lead->save();
            }
            $current->forceFill(['delivery' => $this->pendingDelivery()])->save();

            return [$current, $password];
        }, 3);

        $this->audit($admin, $current, $reissue ? 'access_reissued' : 'notice_resent');
        $this->dispatch($current, $password);
    }

    private function school(User $admin): School
    {
        $school = $this->context->requireCurrent();
        abort_unless($school->status === 'active' && $admin->canManageSchool($school->id), 403);

        return $school;
    }

    private function locked(School $school, Enrollment $enrollment): Enrollment
    {
        School::whereKey($school->id)->where('status', 'active')->lockForUpdate()->firstOrFail();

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
        $password = Str::password(20, symbols: false);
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
            }
        }

        return $delivery;
    }

    private function dispatch(Enrollment $enrollment, #[SensitiveParameter] ?string $password): void
    {
        DB::afterCommit(function () use ($enrollment, $password): void {
            foreach ($enrollment->delivery as $channel => $notification) {
                try {
                    SendEnrollmentNotice::dispatch($enrollment->id, $channel, $notification['id'], $password);
                } catch (Throwable) {
                    Log::warning('Falha ao agendar envio de matrícula', ['enrollment_id' => $enrollment->id, 'channel' => $channel]);
                    SendEnrollmentNotice::recordStatus($enrollment->id, $channel, $notification['id'], 'pending', 'failed');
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
