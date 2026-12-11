<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;

readonly class CertificateTemplate
{
    /** @param array<string, array<string, mixed>> $layout_map */
    public function __construct(
        public Course|School $owner,
        public ?string $template_front_path,
        public ?string $template_back_path,
        public array $layout_map,
        public string $mode,
    ) {}

    public function revision(): string
    {
        return hash('sha256', json_encode([$this->mode, $this->owner->id, $this->template_front_path, $this->template_back_path, $this->layout_map], JSON_THROW_ON_ERROR));
    }
}
