<?php

// ============================================================
//  Front Controller — point d'entrée UNIQUE de l'API REST.
//  Apache (backend/.htaccess puis public/.htaccess) redirige toutes
//  les requêtes /api/... vers ce fichier.
//  Serveur de développement PHP :
//     php -S 127.0.0.1:8000 -t public public/index.php
// ============================================================

declare(strict_types=1);

use App\Core\App;
use App\Core\Request;

$base = dirname(__DIR__);

if (!is_file($base . '/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['succes' => false, 'erreur' => 'Dépendances absentes : exécutez « composer install » dans le dossier backend.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require $base . '/vendor/autoload.php';

App::entetesSecurite();

try {
    $app = new App($base);
    $app->traiter(Request::depuisGlobales())->envoyer();
} catch (Throwable $e) {
    App::depuisException($e)->envoyer();
}
