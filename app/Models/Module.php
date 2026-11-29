<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['school_id', 'course_id', 'type', 'title', 'sort_order'])]
class Module extends CourseRecord
{
    use HasFactory;

    protected $attributes = ['sort_order' => 0];

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }
}
