<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Hidden(['key', 'key_hash'])]
class EnrollmentWebhook extends Model
{
    use HasFactory, SoftDeletes;

    public const array IDENTIFICATION_STRATEGIES = ['offer_only' => 'Somente ID da oferta', 'product_offer' => 'ID do produto + ID da oferta'];

    protected $attributes = ['enabled' => false, 'identification_strategy' => 'offer_only'];

    protected function casts(): array
    {
        return ['key' => 'encrypted', 'enabled' => 'boolean', 'mapping' => 'array', 'mapping_validated_at' => 'immutable_datetime', 'activated_at' => 'immutable_datetime', 'testing_until' => 'immutable_datetime'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function isTesting(): bool
    {
        return ! $this->enabled && $this->testing_until?->isFuture();
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->enabled => 'Ativo',
            $this->isTesting() => 'Em teste',
            $this->activated_at !== null => 'Desativado',
            $this->mapping_validated_at !== null => 'Pronto para ativar',
            $this->mapping !== null => 'Desativado',
            default => 'Não configurado',
        };
    }
}
