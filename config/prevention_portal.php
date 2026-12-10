<?php

return [
    'editors' => array_filter(array_map('trim', explode(',', env('PREVENTION_PORTAL_EDITORS', 'ogamarra@saep.cl')))),
    'max_file_kb' => 102400,
    'max_media_per_post' => 12,
];
