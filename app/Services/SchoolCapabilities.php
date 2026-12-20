<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SchoolCapabilities
{
    public function exclusive(): bool
    {
        return ! (app()->environment('testing') && config('eduflow.licensing.legacy_test_mode') === true);
    }

    public function officialSchoolId(): ?int
    {
        $id = DB::table('platform_settings')->where('id', 1)->value('official_school_id');

        return $id === null ? null : (int) $id;
    }

    public function isOfficial(School $school): bool
    {
        return $school->id !== null && $school->id === $this->officialSchoolId();
    }

    public function isLicensed(School $school): bool
    {
        return $school->operating_mode === 'licensed' && ! $this->isOfficial($school);
    }

    public function canOperate(User $user, School $school): bool
    {
        return $school->status === 'active' && $user->canManageSchool($school->id)
            && app(SchoolContext::class)->current($user)?->is($school) === true;
    }

    public function createOriginal(User $user, School $school): bool
    {
        return $this->canOperate($user, $school) && (! $this->exclusive() || ($user->is_superadmin && $this->isOfficial($school)));
    }

    public function importLicensed(School $school): bool
    {
        return $school->status === 'active' && (! $this->exclusive() || $this->isLicensed($school));
    }

    public function duplicateCourse(User $user, Course $course): bool
    {
        return ! $this->exclusive() || ($this->canOperate($user, $course->school)
            && ($this->createOriginal($user, $course->school) || ($this->isLicensed($course->school) && $course->isLicensed() && app(LicensedCourseComposition::class)->hasOfficialOrigins($course))));
    }

    public function manageLicensing(User $user, School $school): bool
    {
        return $this->canOperate($user, $school) && (! $this->exclusive() || ($user->is_superadmin && $this->isOfficial($school)));
    }

    public function registerOfficial(School $school, bool $apply = false): void
    {
        $this->authorizeConfiguration();
        DB::transaction(function () use ($school, $apply): void {
            $settings = DB::table('platform_settings')->where('id', 1);
            if ($apply && DB::getDriverName() === 'sqlite') {
                $settings->update(['id' => 1]);
            }
            $current = $settings->lockForUpdate()->first();
            $school = School::lockForUpdate()->findOrFail($school->id);
            if (($current->official_school_id !== null && (int) $current->official_school_id !== $school->id)
                || $school->status !== 'active' || $school->users()->where('is_superadmin', false)->exists()
                || DB::table('school_licenses')->where('licensee_school_id', $school->id)->exists()) {
                throw ValidationException::withMessages(['school' => 'A escola não é elegível para registro como oficial. Confira a identidade, os administradores e as licenças anteriores.']);
            }
            if ($apply && $school->operating_mode !== null) {
                $school->forceFill(['operating_mode' => null])->save();
            }
            if ($apply && $current->official_school_id === null) {
                $settings->update(['official_school_id' => $school->id]);
                Log::info('Escola oficial registrada', ['school_id' => $school->id, 'user_id' => auth()->id()]);
            }
        }, 3);
    }

    public function classifyLicensed(School $school, bool $apply = false): void
    {
        $this->authorizeConfiguration();
        DB::transaction(function () use ($school, $apply): void {
            $school = School::lockForUpdate()->findOrFail($school->id);
            if ($this->officialSchoolId() === null || $this->isOfficial($school) || $school->operating_mode === 'independent'
                || DB::table('licensing_offers')->where('producer_school_id', $school->id)->exists()
                || $school->courses()->whereDoesntHave('courseLicenses')->exists()
                || DB::table('school_licenses')->where('licensee_school_id', $school->id)->where('producer_school_id', '!=', $this->officialSchoolId())->exists()) {
                throw ValidationException::withMessages(['school' => 'A classificação exige revisão dos cursos e fornecedores anteriores.']);
            }
            if ($apply && $school->operating_mode !== 'licensed') {
                $school->forceFill(['operating_mode' => 'licensed'])->save();
                Log::info('Escola classificada para licenciamento', ['school_id' => $school->id, 'user_id' => auth()->id()]);
            }
        }, 3);
    }

    private function authorizeConfiguration(): void
    {
        $actor = auth()->user();
        abort_unless($actor ? $actor->is_superadmin && $actor->status === 'active' : app()->runningInConsole(), 403);
    }
}
