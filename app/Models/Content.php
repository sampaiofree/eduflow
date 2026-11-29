<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['school_id', 'course_id', 'module_id', 'type', 'title', 'description', 'is_free', 'status', 'sort_order', 'pdf_path', 'file_version', 'video_url'])]
#[Hidden(['pdf_path', 'video_url'])]
class Content extends CourseRecord
{
    use HasFactory;

    protected $attributes = ['is_free' => false, 'status' => 'draft', 'sort_order' => 0, 'file_version' => 1];

    protected function casts(): array
    {
        return ['is_free' => 'boolean', 'file_version' => 'integer'];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
