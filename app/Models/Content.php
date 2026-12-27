<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['school_id', 'course_id', 'module_id', 'type', 'title', 'description', 'is_free', 'access_level', 'status', 'sort_order', 'external_material_url', 'pdf_path', 'material_format', 'file_version', 'video_url'])]
#[Hidden(['external_material_url', 'pdf_path', 'video_url'])]
class Content extends CourseRecord
{
    use HasFactory;

    public const array LEVELS = ['public' => 'Público', 'registered' => 'Após cadastro', 'paid' => 'Pago'];

    public const array MATERIAL_FORMATS = ['pdf' => 'PDF', 'images' => 'Visual'];

    protected $attributes = ['is_free' => false, 'access_level' => 'paid', 'status' => 'draft', 'sort_order' => 0, 'file_version' => 1];

    protected function casts(): array
    {
        return ['file_version' => 'integer'];
    }

    protected function isFree(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => $this->access_level !== 'paid',
            set: fn (mixed $value): array => ['is_free' => (bool) $value, 'access_level' => $value ? 'public' : 'paid'],
        );
    }

    protected function accessLevel(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['access_level' => $value, 'is_free' => $value !== 'paid']);
    }

    public function licensedCopy(): ?object
    {
        return $this->exists ? DB::table('licensed_contents')->where('content_id', $this->id)->first() : null;
    }

    public function isLicensed(): bool
    {
        return $this->licensedCopy() !== null;
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class)->withPivot(['school_id', 'course_id']);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(ContentPage::class)->orderBy('sort_order')->orderBy('id');
    }
}
