<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    use HasFactory;

    protected $hidden = ['external_payload_hash', 'delivery'];

    protected $attributes = ['source' => 'manual', 'status' => 'active'];

    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime', 'delivery' => 'array'];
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

    /** @return Collection<int, Enrollment> */
    public function noticeEnrollments(): Collection
    {
        return self::where('school_id', $this->school_id)->where('lead_id', $this->lead_id)->where('status', 'active')
            ->whereIn('id', $this->delivery['email']['enrollment_ids'] ?? [$this->id])->with(['course', 'plan'])->orderBy('id')->get();
    }
}
