<?php

use App\Core\Env;

return [
    'name' => Env::get('SESSION_NAME', 'GSSESSID'),
    'idle_timeout' => Env::int('SESSION_IDLE_TIMEOUT', 1800),        // 30 min d'inactivité
    'absolute_timeout' => Env::int('SESSION_ABSOLUTE_TIMEOUT', 28800), // 8 h maximum
];
