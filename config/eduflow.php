<?php

return [
    'pdf_max_kb' => 20480, 'image_max_kb' => 5120,
    'batch_max_files' => 20, 'import_max_items' => 500,
    'image_batch_max_files' => 50,
    'material_max_pages' => 120,
    'material_max_pixels' => 8_000_000,
    'material_max_dimension' => 4096,
    'material_stage_minutes' => 120,
    'signed_url_seconds' => 600,

    'integrations' => [
        'smtp_endpoints' => array_filter(array_map('trim', explode(',', (string) env('EDUFLOW_SMTP_ALLOWED_ENDPOINTS', '')))),
        'chait_idempotency_confirmed' => (bool) env('EDUFLOW_CHAIT_IDEMPOTENCY_CONFIRMED', false),
        'chait_hosts' => array_filter(array_map('trim', explode(',', (string) env('EDUFLOW_CHAIT_ALLOWED_HOSTS', '')))),
    ],

    'reserved_slugs' => ['admin', 'up', 'storage', 'livewire', 'build', 'preview', 'api'],
];
