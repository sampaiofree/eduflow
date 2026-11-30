<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Lead extends Model
{
    protected $fillable = ['school_id', 'first_course_id', 'name', 'whatsapp_normalized', 'attribution', 'commercial_contact_allowed', 'consent_recorded_at', 'notice_version', 'last_seen_at'];

    protected function casts(): array
    {
        return ['attribution' => 'array', 'commercial_contact_allowed' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function firstCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'first_course_id');
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'lead_course_interests')->withTimestamps();
    }
}
