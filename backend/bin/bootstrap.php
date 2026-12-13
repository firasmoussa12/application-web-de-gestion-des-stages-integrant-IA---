<?php

// Initialisation commune des scripts en ligne de commande.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Script réservé à la ligne de commande.');
}

$base = dirname(__DIR__);
require $base . '/vendor/autoload.php';

App\Core\Env::charger($base . '/.env');
App\Core\Config::charger($base . '/config');
