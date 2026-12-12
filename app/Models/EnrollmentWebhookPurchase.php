<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EnrollmentWebhookPurchase extends Model
{
    use HasFactory;

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'results' => 'array'];
    }
}
