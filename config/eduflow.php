<?php

return [
    'pdf_max_kb' => 20480, 'image_max_kb' => 5120,
    'batch_max_files' => 20, 'import_max_items' => 500,
    'image_batch_max_files' => 50,
    'material_max_pages' => 120,
    'material_max_pixels' => 8_000_000,
    'material_max_dimension' => 4096,
    'material_stage_minutes' => 120,
    'media_url' => env('EDUFLOW_MEDIA_URL'),
    'media_purge_token' => env('EDUFLOW_MEDIA_PURGE_TOKEN'),
    'media_zone_id' => env('EDUFLOW_MEDIA_ZONE_ID'),

    'reserved_slugs' => ['admin', 'up', 'storage', 'livewire', 'build', 'preview', 'api'],
];
