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

        return $user->is_superadmin ? School::orderBy('name')->get() : $user->schools()->orderBy('name')->get();
    }

    public function current(?User $user = null): ?School
    {
        $schools = $this->available($user ?? auth()->user());
        if ($schools->count() === 1) {
            return $schools->first();
        }

        return $schools->firstWhere('id', session('school_context_id'));
    }

    public function requireCurrent(): School
    {
        $school = $this->current();
        abort_unless($school, 403, 'Selecione uma escola no topo do painel.');

        return $school;
    }
}
