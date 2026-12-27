<?php

namespace App\Models;

use App\Services\CertificateTemplateResolver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['school_id', 'course_id', 'title', 'hours', 'model_image_path', 'model_images', 'description', 'requirements', 'status', 'sort_order'])]
class Certificate extends CourseRecord
{
    use HasFactory;

    public const int MAX_MODEL_IMAGES = 6;

    public const int MAX_IMAGE_LABEL_LENGTH = 60;

    protected $attributes = ['status' => 'draft', 'sort_order' => 0, 'issue_enabled' => false, 'template_mode' => 'custom'];

    protected function casts(): array
    {
        return ['hours' => 'integer', 'model_images' => 'array', 'issue_enabled' => 'boolean', 'layout_map' => 'array'];
    }

    /** @return list<array{path: string, label?: ?string, thumbnail?: string}> */
    public function modelImages(): array
    {
        return $this->model_images ?? ($this->model_image_path ? [['path' => $this->model_image_path, 'label' => null]] : []);
    }

    public function reviewRevision(): string
    {
        $template = app(CertificateTemplateResolver::class)->resolve($this);

        return hash('sha256', json_encode([$template->revision(), $this->school->name, $this->course->title, $this->only(['title', 'hours', 'requirements', 'description', 'curriculum_text', 'model_images'])], JSON_THROW_ON_ERROR));
    }

    public function issuedCertificates(): HasMany
    {
        return $this->hasMany(IssuedCertificate::class);
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class)->withPivot(['school_id', 'course_id']);
    }
}
