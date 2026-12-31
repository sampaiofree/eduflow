<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PartnerSchoolDeletion
{
    public function __construct(private SchoolStorage $storage, private PartnerPlatform $platform) {}

    /** @return array{id: int, name: string, slug: string, administrators: list<int>} */
    public function preview(School $school): array
    {
        Gate::authorize('delete', $school);

        return [
            'id' => $school->id,
            'name' => $school->name,
            'slug' => $school->slug,
            'administrators' => $school->users()->where('is_superadmin', false)
                ->whereDoesntHave('schools', fn ($query) => $query->whereKeyNot($school))
                ->orderBy('users.id')->pluck('users.id')->all(),
        ];
    }

    /** @param array{id: int, name: string, slug: string, administrators: list<int>} $preview */
    public function delete(array $preview): void
    {
        DB::transaction(function () use ($preview): void {
            $actor = User::lockForUpdate()->findOrFail(auth()->id());
            $school = School::lockForUpdate()->findOrFail($preview['id']);
            Gate::forUser($actor)->authorize('delete', $school);
            $administrators = User::whereKey($preview['administrators'])->orderBy('id')->lockForUpdate()->get();
            if ($this->preview($school) !== $preview) {
                throw ValidationException::withMessages(['school' => 'A escola ou seus administradores mudaram. Abra a confirmação novamente.']);
            }

            $id = $school->id;
            if (DB::table('licensing_offers')->where('producer_school_id', $id)->exists()) {
                throw ValidationException::withMessages(['school' => 'Esta escola fornece cursos para outras escolas. A exclusão afetaria o catálogo de origem.']);
            }
            $this->scheduleMediaCleanup($school);
            $this->deleteLicenses($id);
            DB::table('partner_revisions')->whereIn('content_id', DB::table('contents')->where('school_id', $id)->select('id'))->delete();
            foreach ([
                'issued_certificates', 'enrollment_webhook_purchases', 'enrollments', 'leads',
                'payment_offer_mappings', 'enrollment_webhooks', 'courses', 'partner_media', 'partner_registrations',
            ] as $table) {
                DB::table($table)->where('school_id', $id)->delete();
            }

            DB::table('licensing_orders')->where('target_school_id', $id)->update(['target_school_id' => null, 'buyer_user_id' => null]);
            $school->delete();

            $ids = $administrators->modelKeys();
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
            DB::table('password_reset_tokens')->whereIn('email', $administrators->pluck('email'))->delete();
            DB::table('partner_registrations')->whereNull('school_id')->whereIn('user_id', $ids)->delete();
            foreach ($administrators as $administrator) {
                abort_if($administrator->is_superadmin || $administrator->schools()->lockForUpdate()->exists(), 409);
                $administrator->delete();
            }
            $this->platform->audit(app(SchoolContext::class)->requireCurrent()->id, 'partner_deleted', [
                'school_id' => $id, 'administrators_deleted' => count($ids),
            ]);
        }, 3);
    }

    private function deleteLicenses(int $schoolId): void
    {
        $licenses = DB::table('school_licenses')->where('licensee_school_id', $schoolId)->select('id');
        DB::table('licensing_audits')->where('scope_school_id', $schoolId)->delete();
        DB::table('licensing_audits')->whereIn('license_id', $licenses)->update(['license_id' => null]);
        foreach (['school_credit_uses', 'license_credit_uses', 'license_credit_entries', 'license_credit_debts', 'license_credit_units', 'license_credit_lots'] as $table) {
            DB::table($table)->whereIn('license_id', $licenses)->delete();
        }
        foreach (['school_credit_entries', 'school_credit_units', 'school_credit_lots'] as $table) {
            DB::table($table)->where('school_id', $schoolId)->delete();
        }
        DB::table('licensed_contents')->whereIn('course_license_id', DB::table('course_licenses')->where('licensee_school_id', $schoolId)->select('id'))->delete();
        foreach (['licensing_imports', 'course_licenses', 'school_licenses'] as $table) {
            DB::table($table)->where('licensee_school_id', $schoolId)->delete();
        }
    }

    private function scheduleMediaCleanup(School $school): void
    {
        $id = $school->id;
        $media = DB::table('partner_media')->where('school_id', $id)->get(['path', 'storage_version'])->groupBy('storage_version');
        $official = app(SchoolCapabilities::class)->officialSchoolId();
        $settings = $this->storage->settings($id);
        DB::afterCommit(function () use ($id, $media, $official, $settings): void {
            foreach ($media as $version => $files) {
                $paths = $files->pluck('path')->filter(fn (string $path): bool => $this->storage->authorizedPath($path, "schools/$id/"));
                $this->storage->deleteUncommitted($official, $version, $paths->all());
            }
            if ($settings) {
                try {
                    $this->storage->perform(fn (): bool => $this->storage->disk($settings)->deleteDirectory("schools/$id"));
                } catch (MediaUnavailable) {
                    Log::warning('Falha ao limpar os arquivos da escola excluída', ['school_id' => $id]);
                }
            }
        });
    }
}
