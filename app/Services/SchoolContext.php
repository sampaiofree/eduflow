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
        $schools = $this->available($user ?? auth()->user());
        if ($schools->count() === 1) {
            return $schools->first();
        }

        return $schools->firstWhere('id', session('school_context_id'));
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
