<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AdministratorWriter
{
    public function update(User $user, array $data): User
    {
        Gate::authorize('update', $user);

        return DB::transaction(function () use ($user, $data): User {
            User::where('is_superadmin', true)->where('status', 'active')->orderBy('id')->lockForUpdate()->get(['id']);
            $user = User::lockForUpdate()->findOrFail($user->id);
            $user->fill($data);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            if (! $user->is_superadmin && $user->schools()->lockForUpdate()->limit(2)->get(['schools.id'])->count() > 1) {
                throw ValidationException::withMessages(['data.schools' => 'Cada administrador pode gerenciar apenas uma escola.']);
            }
            Log::info('Conta administrativa atualizada', ['user_id' => $user->id, 'actor_id' => auth()->id(), 'status' => $user->status, 'is_superadmin' => $user->is_superadmin]);

            return $user;
        });
    }
}
