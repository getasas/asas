<?php

return [
    'disk' => 'public',

    /*
     * POST /api/v1/client/upload needs a logged-in user (default). On: guests may upload too (files a form
     * needs before sign-up, such as ID documents), limited to guest_upload_per_hour per IP. Unattached
     * uploads are removed by media:clean-orphaned.
     */
    'public_upload'         => (bool) env('MEDIA_PUBLIC_UPLOAD', false),
    'guest_upload_per_hour' => (int) env('MEDIA_GUEST_UPLOAD_LIMIT', 10),

    /*
     * Media placeholder URLs — returned when a model has no media attached.
     *
     * Priority: model-specific → collection default → fallback
     *
     * Structure:
     *   'placeholders' => [
     *       'fallback' => 'https://...default.png',          // Global fallback
     *       'default'  => ['image' => '...', 'flag' => '...'], // Per-collection defaults
     *       'user'     => ['image' => '...avatar.png'],        // Model-specific
     *       'country'  => ['flag' => '...flag.png'],
     *   ]
     */
    'placeholders' => [
        'fallback' => 'https://ui-avatars.com/api/?name=N&background=f3f4f6&color=9ca3af&size=200',

        'default' => [
            'image' => 'https://ui-avatars.com/api/?name=N&background=f3f4f6&color=9ca3af&size=200',
            'flag'  => 'https://ui-avatars.com/api/?name=🏳&background=e5e7eb&color=6b7280&size=64',
        ],

        'user' => [
            'image' => 'https://ui-avatars.com/api/?name=U&background=dbeafe&color=1d4ed8&size=200',
        ],

        'country' => [
            'flag' => 'https://ui-avatars.com/api/?name=🏳&background=e5e7eb&color=6b7280&size=64',
        ],

        'category' => [
            'image' => 'https://ui-avatars.com/api/?name=C&background=fef3c7&color=d97706&size=200',
        ],

        'slider' => [
            'image' => 'https://ui-avatars.com/api/?name=S&background=e0e7ff&color=4f46e5&size=400',
        ],
    ],

    /*
     * Image optimization settings.
     */
    'image_optimization' => [
        'enabled'            => env('MEDIA_IMAGE_OPTIMIZATION_ENABLED', true),
        'convert_to_webp'    => env('MEDIA_CONVERT_IMAGES_TO_WEBP', true),
        'webp_quality'       => (int) env('MEDIA_WEBP_QUALITY', 82),
        'convert_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/gif',
        ],
    ],

    /*
     * Responsive image variants generated on upload (requires GD).
     */
    'variants_enabled' => env('MEDIA_VARIANTS_ENABLED', true),

    'variants' => [
        'thumbnail' => ['width' => 150, 'height' => 150, 'fit' => 'cover'],
        'medium'    => ['width' => 800, 'height' => 800, 'fit' => 'contain'],
        'large'     => ['width' => 1920, 'height' => 1920, 'fit' => 'contain'],
    ],

    /*
     * Hours before unattached temp uploads are purged.
     */
    'orphan_ttl_hours' => (int) env('MEDIA_ORPHAN_TTL_HOURS', 6),

    /*
     * The maximum file upload size in kilobytes (KB).
     */
    'max_upload_size' => 10240, // (10MB)

    /*
     * Allowed mime types for file uploads
     */
    'allowed_mimes' => [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'pdf',
        'avi', 'mov', 'wmv', 'flv', 'mkv', 'mp4',
        'mp3', 'wav',
    ],

    /*
     * Per-user storage quota in bytes (e.g., 500MB).
     * 0 means unlimited.
     */
    'storage_quota' => 524288000,
];
