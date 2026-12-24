<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Post picture uploads
    |--------------------------------------------------------------------------
    |
    | The folder itself is configured on the "uploads" disk in config/filesystems.php
    | (UPLOADS_ROOT). This is the combined size allowed across every file under that root;
    | once it is reached further uploads are rejected until existing pictures are removed.
    |
    */

    'max_total_bytes' => (int) env('UPLOADS_MAX_TOTAL_BYTES', 1024 * 1024 * 1024),

];
