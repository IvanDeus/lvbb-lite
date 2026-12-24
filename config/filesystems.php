<?php

$uploadsRoot = env('UPLOADS_ROOT', 'uploads');
$uploadsRoot = is_string($uploadsRoot) && $uploadsRoot !== '' ? $uploadsRoot : 'uploads';
$uploadsRoot = str_starts_with($uploadsRoot, '/') ? $uploadsRoot : base_path($uploadsRoot);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // User avatars live in the docroot, next to the four committed presets, so they are
        // served with no storage:link. Paths handed to this disk are always relative
        // ('uploads/12.webp' or 'fem-a1.png'): Flysystem prefixes anything else onto this root,
        // so an absolute path would silently land under storage/app.
        'avatars' => [
            'driver' => 'local',
            'root' => public_path('avatars'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/avatars',
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        // Resized pictures attached to posts. The root is configurable with UPLOADS_ROOT and
        // defaults to the gitignored uploads/ directory; the board serves it itself through the
        // post_picture route, so the folder does not have to live inside public/.
        'uploads' => [
            'driver' => 'local',
            'root' => $uploadsRoot,
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/uploads',
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
