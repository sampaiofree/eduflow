<?php

namespace App\Models;

use Database\Factories\ContentPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['school_id', 'image_path', 'thumbnail_path', 'reading_path', 'original_filename', 'width', 'height', 'sort_order'])]
#[Hidden(['image_path', 'thumbnail_path', 'reading_path'])]
class ContentPage extends Model
{
    /** @use HasFactory<ContentPageFactory> */
    use HasFactory;

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
