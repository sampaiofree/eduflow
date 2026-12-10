<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Lead extends Authenticatable
{
    protected $hidden = ['password', 'password_reset_challenge'];

    protected $fillable = ['school_id', 'first_course_id', 'name', 'whatsapp_normalized', 'attribution', 'commercial_contact_allowed', 'consent_recorded_at', 'notice_version', 'last_seen_at'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'must_change_password' => 'boolean', 'temporary_password_expires_at' => 'immutable_datetime', 'password_reset_challenge' => 'array', 'attribution' => 'array', 'commercial_contact_allowed' => 'boolean', 'consent_recorded_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $email): ?string => filled($email) ? mb_strtolower(trim($email)) : null);
    }

    public function firstCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'first_course_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function issuedCertificates(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class);
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'lead_course_interests')->withTimestamps();
    }
}
