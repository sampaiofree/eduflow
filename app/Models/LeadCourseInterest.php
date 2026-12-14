<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadCourseInterest extends Model
{
    protected $hidden = ['delivery'];

    protected function casts(): array
    {
        return ['delivery' => 'array', 'registered_at' => 'immutable_datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
