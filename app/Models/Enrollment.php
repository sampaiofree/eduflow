<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class Enrollment extends Model
{
    use HasFactory;

    protected $hidden = ['external_payload_hash', 'delivery'];

    protected $attributes = ['source' => 'manual', 'status' => 'active'];

    protected function casts(): array
    {
        return ['certificate_hours' => 'integer', 'revoked_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'delivery' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (Enrollment $enrollment): void {
            $enrollment->certificate_hours = $enrollment->plan()->where('school_id', $enrollment->school_id)
                ->where('course_id', $enrollment->course_id)->value('certificate_hours');
        });
        static::created(function (Enrollment $enrollment): void {
            DB::table('courses')->where('id', $enrollment->course_id)->where('school_id', $enrollment->school_id)->whereNull('first_enrolled_at')->update(['first_enrolled_at' => $enrollment->created_at]);
        });
        static::saving(function (Enrollment $enrollment): void {
            if ($enrollment->exists && $enrollment->isDirty('certificate_hours')) {
                throw ValidationException::withMessages(['certificate_hours' => 'A carga horária contratada é definitiva.']);
            }
            if ($enrollment->exists && $enrollment->getOriginal('status') === 'cancelled' && $enrollment->isDirty('status')) {
                throw ValidationException::withMessages(['enrollment' => 'Uma matrícula cancelada é definitiva.']);
            }
        });
        static::deleting(function (Enrollment $enrollment): void {
            if ($enrollment->course->isLicensed()) {
                throw ValidationException::withMessages(['enrollment' => 'Cancele a matrícula para preservar o histórico de licenciamento.']);
            }
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function canDeliverPassword(#[SensitiveParameter] string $password): bool
    {
        $lead = $this->lead;
        $valid = $lead->must_change_password
            ? $lead->temporary_password_expires_at?->isFuture()
            : $this->source === 'manual' && $this->created_at->gt(now()->subDay()) && $lead->temporary_password_expires_at === null;

        return $valid && Hash::check($password, (string) $lead->password);
    }

    /** @return Collection<int, Enrollment> */
    public function noticeEnrollments(): Collection
    {
        return self::where('school_id', $this->school_id)->where('lead_id', $this->lead_id)->where('status', 'active')
            ->whereIn('id', $this->delivery['email']['enrollment_ids'] ?? [$this->id])->with(['course', 'plan'])->orderBy('id')->get();
    }
}
