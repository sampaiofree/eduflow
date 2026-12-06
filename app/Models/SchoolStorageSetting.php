<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['account_id', 'bucket', 'public_url', 'access_key_id', 'secret_access_key', 'verified_at', 'version'])]
#[Hidden(['access_key_id', 'secret_access_key'])]
class SchoolStorageSetting extends Model
{
    use HasFactory;

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'access_key_id' => 'encrypted',
            'secret_access_key' => 'encrypted',
            'verified_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
