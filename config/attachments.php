<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attachment disk
    |--------------------------------------------------------------------------
    |
    | The filesystem disk the attached files are kept on. It has to be a private disk: the files are only handed
    | out through the application, to the members of the teams the epic belongs to.
    |
    */

    'disk' => env('ATTACHMENTS_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Largest attachment
    |--------------------------------------------------------------------------
    |
    | In kilobytes. The web server and PHP (`upload_max_filesize`, `post_max_size`) have to allow it as well.
    |
    */

    'maximum_kilobytes' => 20480,

];
