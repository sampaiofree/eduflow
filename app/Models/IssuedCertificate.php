<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class IssuedCertificate extends Model
{
    use HasFactory;

    protected $hidden = ['cpf', 'front_image_path', 'back_image_path'];

    protected $attributes = ['status' => 'draft', 'name_changed_once' => false, 'show_cpf' => false];

    protected function casts(): array
    {
        return [
            'cpf' => 'encrypted',
            'show_cpf' => 'boolean',
            'name_changed_once' => 'boolean',
            'start_date' => 'immutable_date',
            'completion_date' => 'immutable_date',
            'hours_snapshot' => 'integer',
        ];
    }

    protected function issuedAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?Carbon => $value === null ? null : Carbon::parse($value, 'UTC'),
            set: fn (?\DateTimeInterface $value): ?string => $value === null ? null : Carbon::instance($value)->utc()->toDateTimeString(),
        );
    }

    /** @param Builder<IssuedCertificate> $query */
    #[Scope]
    protected function issued(Builder $query): void
    {
        $query->where('status', 'issued');
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    /** @param Builder<IssuedCertificate> $query */
    #[Scope]
    protected function finalized(Builder $query): void
    {
        $query->whereIn('status', ['issued', 'disabled']);
    }

    public function statusLabel(): string
    {
        return $this->status === 'disabled' ? 'Desativado' : 'Ativo';
    }

    public function isFinalized(): bool
    {
        return in_array($this->status, ['issued', 'disabled'], true);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function verificationUrl(): string
    {
        return self::verificationLink($this->school_id, $this->verification_token);
    }

    public static function verificationLink(int $schoolId, string $token): string
    {
        return rtrim(config('app.url'), '/').route('public.certificate.verify', [
            'schoolId' => $schoolId,
            'token' => $token,
        ], absolute: false);
    }
}
