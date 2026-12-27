<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class SchoolContext
{
    public function available(?User $user): Collection
    {
        if (! $user || $user->status !== 'active') {
            return new Collection;
        }

        if ($user->is_superadmin) {
            return School::orderBy('name')->get();
        }
        $capabilities = app(SchoolCapabilities::class);
        $officialId = $capabilities->exclusive() ? $capabilities->officialSchoolId() : null;

        return $user->schools()->when($officialId !== null, fn ($query) => $query->where('schools.id', '!=', $officialId))->orderBy('name')->get();
    }

    public function current(?User $user = null): ?School
    {
        $user ??= auth()->user();
        if ($user?->is_superadmin && $user->status === 'active') {
            $id = session('school_context_id') ?? app(SchoolCapabilities::class)->officialSchoolId();
            if ($id !== null) {
                return School::find($id);
            }
        }

        $schools = $this->available($user);
        if ($schools->count() === 1) {
            return $schools->first();
        }

        return $schools->firstWhere('id', session('school_context_id'));
    }

    public function adminMode(): ?string
    {
        $user = auth()->user();
        if (! $user?->is_superadmin || $user->status !== 'active') {
            return null;
        }

        $officialId = app(SchoolCapabilities::class)->officialSchoolId();
        if ($officialId === null) {
            return null;
        }

        if ((int) session('school_context_id', $officialId) !== $officialId) {
            return 'support';
        }

        return session('admin_mode') === 'school' ? 'school' : 'platform';
    }

    public function isPlatform(): bool
    {
        return $this->adminMode() === 'platform';
    }

    public function switchMode(string $mode, School $school): void
    {
        abort_unless($this->adminMode() !== null && in_array($mode, ['school', 'platform', 'support'], true), 403);
        $official = app(SchoolCapabilities::class)->isOfficial($school);
        abort_unless($mode === 'support' ? ! $official : $official, 403);

        session(['school_context_id' => $school->id, 'admin_mode' => $mode]);
    }

    public function currentPartner(): ?School
    {
        $school = $this->current();

        return $school?->partner_since && $school->status === 'active' && app(SchoolCapabilities::class)->isLicensed($school)
            ? $school
            : null;
    }

    public function requireCurrent(): School
    {
        $school = $this->current();
        abort_unless($school, 403, 'Selecione uma escola no topo do painel.');

        return $school;
    }
}
