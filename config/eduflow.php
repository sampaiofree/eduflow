<?php

return [
    'course_cover_upload' => env('EDUFLOW_COURSE_COVER_UPLOAD', false),
    'pdf_max_kb' => 20480, 'image_max_kb' => 5120,
    'batch_max_files' => 20, 'import_max_items' => 500,
    'image_batch_max_files' => 50,
    'material_max_pages' => 120,
    'material_max_pixels' => 8_000_000,
    'material_max_dimension' => 4096,
    'material_stage_minutes' => 120,
    'signed_url_seconds' => 600,

    'integrations' => [
        'kavoo_verified_relays' => json_decode((string) env('EDUFLOW_KAVOO_VERIFIED_RELAYS', '{}'), true) ?: [],
        'chait_idempotency_confirmed' => (bool) env('EDUFLOW_CHAIT_IDEMPOTENCY_CONFIRMED', false),
    ],

    'licensing' => [
        'pilot_emails' => env('EDUFLOW_LICENSING_PILOT_EMAILS'),
        'enabled' => env('EDUFLOW_LICENSING_ENABLED', false) === true,
        'auto_confirm_registration' => env('EDUFLOW_PARTNER_AUTO_CONFIRM', false) === true,
        'sales_enabled' => env('EDUFLOW_LICENSING_SALES_ENABLED', false) === true,
        'imports_enabled' => env('EDUFLOW_LICENSING_IMPORTS_ENABLED', false) === true,
        'enrollments_enabled' => env('EDUFLOW_LICENSING_ENROLLMENTS_ENABLED', false) === true,
        'document_key' => env('EDUFLOW_LICENSING_DOCUMENT_KEY'),
        'paid_provider_verified' => env('EDUFLOW_LICENSING_PAID_PROVIDER_VERIFIED', false) === true,
    ],

    'reserved_slugs' => ['admin', 'up', 'storage', 'livewire', 'build', 'preview', 'api', 'creditos-globais'],
];
