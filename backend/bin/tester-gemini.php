<?php

// ============================================================
//  bin/tester-gemini.php — vérifie la configuration de Gemini
//
//     php bin/tester-gemini.php
//
//  Envoie une petite requête de test avec la clé de backend/.env et
//  affiche un diagnostic clair (clé, modèle, quota, SSL, réseau).
// ============================================================

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Services\GeminiException;
use App\Services\GeminiService;

$cle = trim((string)Config::get('gemini.api_key', ''));
echo "Clé GEMINI_API_KEY : " . ($cle === '' ? 'ABSENTE' : substr($cle, 0, 4) . '… (' . strlen($cle) . ' caractères)') . PHP_EOL;
echo 'Modèle             : ' . Config::get('gemini.model') . PHP_EOL;
echo 'Modèles de secours : ' . (Config::get('gemini.fallback_models') ?: '(aucun)') . PHP_EOL;
echo 'Extension cURL     : ' . (function_exists('curl_init') ? 'OK' : 'MANQUANTE (activez extension=curl dans php.ini)') . PHP_EOL;

try {
    $debut = microtime(true);
    $reponse = GeminiService::depuisConfiguration()->genererJson(
        'Réponds uniquement en JSON.',
        'Renvoie {"ok": true}.',
        ['type' => 'OBJECT', 'properties' => ['ok' => ['type' => 'BOOLEAN']], 'required' => ['ok']]
    );
    printf("\n✔ Gemini fonctionne (%.1f s) : %s\n", microtime(true) - $debut, json_encode($reponse));
    exit(0);
} catch (GeminiException $e) {
    echo "\n✘ " . $e->getMessage() . PHP_EOL;
    echo "  (détail technique dans backend/storage/logs/app.log)" . PHP_EOL;
    exit(1);
}
