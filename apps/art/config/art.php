<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Media Inbox Disk
    |--------------------------------------------------------------------------
    |
    | The filesystem disk containing incoming source artwork images (e.g. JP2,
    | TIFF) scanned during imports. Files are normalized and copied into the
    | configured MediaLibrary disk; source files in this inbox are never deleted.
    |
    */
    'media_inbox_disk' => env('MEDIA_INBOX_DISK', 'media-inbox'),

    /*
    |--------------------------------------------------------------------------
    | Pyramidal Normalization
    |--------------------------------------------------------------------------
    |
    | When enabled, non-JP2 images ingested via import or admin upload are
    | converted to tiled pyramidal TIFF (PTIF) for IIPImage server. Existing
    | JP2 files are preserved as-is without re-encoding.
    |
    */
    'pyramidal_conversion' => env('ARTWORK_PYRAMIDAL_CONVERSION', true),

    /*
    |--------------------------------------------------------------------------
    | Supported Image Extensions
    |--------------------------------------------------------------------------
    |
    | Extensions searched when scanning source media folders.
    |
    */
    'supported_extensions' => ['jp2', 'tif', 'tiff', 'jpg', 'jpeg', 'png', 'webp'],
];
