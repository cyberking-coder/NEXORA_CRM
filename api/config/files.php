<?php

declare(strict_types=1);

/*
| The file service (D-027): browsers upload straight to the private bucket with a presigned
| PUT, then a queued job checks size, real type (magic bytes) and viruses before anyone can
| download the file through a 10-minute signed link.
*/
return [
    'disk' => env('FILES_DISK', env('FILESYSTEM_DISK', 's3')),

    'max_bytes' => (int) env('FILES_MAX_MB', 25) * 1024 * 1024,

    // Minutes a presigned upload or download link stays valid.
    'upload_ttl' => 15,
    'download_ttl' => 10,

    // Extension → MIME types the content may really be (detected from its bytes).
    'types' => [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-comma-separated-values'],
    ],

    // Which types each purpose accepts.
    'purposes' => [
        'document' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'csv'],
        'import' => ['csv', 'xlsx'],
    ],

    'clamav' => [
        'host' => env('CLAMAV_HOST') ?: null,
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => 30,
    ],

    // Refuse files that could not be scanned (no scanner configured, or it failed).
    'scan_required' => (bool) env('FILES_SCAN_REQUIRED', env('APP_ENV') === 'production'),
];
