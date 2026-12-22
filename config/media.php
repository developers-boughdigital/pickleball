<?php

/*
 * Where uploaded pictures (venue, club and coach photos) are kept. Set in System Settings > Image storage;
 * these .env values are only the starting point. See App\Support\Media\MediaStorage.
 */
return [
    // "public": a folder inside the website's public folder. "s3": Amazon S3 or an S3-compatible service.
    'driver' => env('MEDIA_DRIVER', 'public'),

    // How much to compress pictures, 0 to 80 (%). 0 keeps every detail (lossless WebP); more means smaller files.
    'compression' => (int) env('MEDIA_COMPRESSION', 0),

    // The folder inside the public folder, and also the start of every file's name on S3.
    'folder' => env('MEDIA_FOLDER', 'uploads'),

    's3' => [
        'key' => env('MEDIA_S3_KEY'),
        'secret' => env('MEDIA_S3_SECRET'),
        'region' => env('MEDIA_S3_REGION', 'ap-southeast-2'),
        'bucket' => env('MEDIA_S3_BUCKET'),
        // Only for S3-compatible services (Cloudflare R2, DigitalOcean Spaces, Wasabi...). Empty for Amazon.
        'endpoint' => env('MEDIA_S3_ENDPOINT'),
        // The address pictures are shown from, if not the bucket's own (a CDN or custom domain).
        'url' => env('MEDIA_S3_URL'),
    ],
];
