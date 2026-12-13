<?php

// ============================================================
//  Faux microservice de Deep Learning pour les tests PHP
//  (évite d'exiger Python / TensorFlow pour lancer tests/run.php).
//  php -S 127.0.0.1:<port> tests/Support/ml_mock.php
//
//  Même contrat que mlservice/app.py : GET /health, POST /predict.
//  Score de TEST uniquement : 0,55 × compétences + 0,25 × expérience + 0,20 × formation.
//  Le mode (ok, panne, incoherent, hors_bornes) est lu dans ML_MOCK_MODE ;
//  les requêtes sont journalisées dans ML_MOCK_LOG (contrôle des données transmises).
// ============================================================

declare(strict_types=1);

$mode = trim((string)@file_get_contents((string)getenv('ML_MOCK_MODE'))) ?: 'ok';
$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$brut = (string)file_get_contents('php://input');
file_put_contents((string)getenv('ML_MOCK_LOG'), json_encode(['uri' => $uri, 'corps' => $brut], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
header('Content-Type: application/json');

if ($mode === 'panne') {
    http_response_code(503);
    echo json_encode(['erreur' => 'indisponible']);
    exit;
}
if ($uri === '/health') {
    echo json_encode(['statut' => 'ok', 'modele' => ['architecture' => '3 → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)', 'date_entrainement' => '2026-12-13T08:00:00+00:00'], 'metriques' => ['mae' => 0.04]]);
    exit;
}
$req = json_decode($brut, true);
$scores = [];
foreach ((array)($req['criteres'] ?? []) as $c) {
    $scores[] = round(0.55 * $c['skills_match'] + 0.25 * $c['experience_match'] + 0.20 * $c['education_match'], 4);
}
if ($mode === 'incoherent') {
    array_pop($scores);
} elseif ($mode === 'hors_bornes') {
    $scores[0] = 7.5;
}
echo json_encode(['scores' => $scores, 'modele' => ['nom' => 'mock']]);
