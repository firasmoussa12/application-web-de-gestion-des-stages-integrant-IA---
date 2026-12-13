<?php

use App\Core\Env;

return [
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string)Env::get('ALLOWED_ORIGINS', 'http://localhost:4200,http://127.0.0.1:4200'))))),
    // Développement : accepte http://localhost:<port> (ng serve). Mettre false en production.
    'allow_localhost_any_port' => Env::bool('ALLOW_LOCALHOST_ANY_PORT', false),
];
