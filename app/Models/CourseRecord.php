<?php

namespace App\Models;

use App\Services\CourseRecordWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class CourseRecord extends Model
{
    protected static function booted(): void
    {
        static::saving(function (CourseRecord $record): void {
            app(CourseRecordWriter::class)->validateRecord($record);
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
