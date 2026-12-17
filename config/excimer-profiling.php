<?php

declare(strict_types=1);

return [
    // Registers the middleware and command. Recording still requires a temporary grant.
    'enabled' => env('APP_PROFILING', false),

    // Use a private Laravel filesystem disk and a path relative to its root.
    'disk' => 'local',
    'path' => 'excimer',
];
