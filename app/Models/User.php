<?php

namespace App\Models;

use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'email', 'password', 'is_superadmin', 'status'])]
#[Hidden(['password', 'remember_token', 'whatsapp', 'whatsapp_verified_at'])]
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $attributes = ['status' => 'active', 'is_superadmin' => false];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'whatsapp_verified_at' => 'datetime', 'password' => 'hashed', 'is_superadmin' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->exists && $user->getOriginal('is_superadmin') && $user->getOriginal('status') === 'active' && (! $user->is_superadmin || $user->status !== 'active') && ! static::where('is_superadmin', true)->where('status', 'active')->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'Mantenha pelo menos um superadministrador ativo.']);
            }
        });
        static::deleting(function (User $user): void {
            if ($user->is_superadmin && $user->status === 'active' && ! static::where('is_superadmin', true)->where('status', 'active')->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'O último superadministrador ativo não pode ser excluído.']);
            }
        });
    }

    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class);
    }

    public function canManageSchool(int $schoolId): bool
    {
        if ($this->status !== 'active') {
            return false;
        }
        if ($this->is_superadmin) {
            return true;
        }
        $capabilities = app(SchoolCapabilities::class);

        if ($capabilities->exclusive()) {
            return $capabilities->officialSchoolId() !== $schoolId && $this->schools()->limit(2)->pluck('schools.id')->all() === [$schoolId];
        }

        return $this->schools()->whereKey($schoolId)->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->status !== 'active') {
            return false;
        }
        if ($this->is_superadmin) {
            return true;
        }
        $schoolCount = $this->schools()->count();
        if ($schoolCount > 0) {
            return $schoolCount === 1 || ! app(SchoolCapabilities::class)->exclusive();
        }

        return app(PartnerPlatform::class)->open() || DB::table('partner_registrations')->where('email', $this->email)->where('invitation', true)->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '>', now())->exists();
    }
}
