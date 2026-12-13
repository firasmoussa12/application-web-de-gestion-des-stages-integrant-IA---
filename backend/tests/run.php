<?php

// ============================================================
//  tests/run.php — tests automatisés du backend
//
//     php tests/run.php
//
//  1. Tests unitaires (validation, calculs, PDF, routeur).
//  2. Tests d'intégration HTTP de bout en bout :
//     - une base de TEST est créée à partir de l'ancien schéma
//       (database/legacy/schema.sql, avec ses données) pour vérifier
//       la compatibilité, puis migrée avec bin/migrate.php ;
//     - un serveur PHP est démarré sur cette base ;
//     - les parcours administrateur, encadreur et stagiaire sont joués,
//       y compris les tentatives d'accès non autorisées (IDOR, CSRF, RBAC).
//  La base de développement n'est JAMAIS modifiée (base dédiée *_test).
//
//  Variables : TEST_DB_HOST, TEST_DB_USER, TEST_DB_PASS, TEST_DB_NAME, TEST_PORT
// ============================================================

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

$base = dirname(__DIR__);
require $base . '/vendor/autoload.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/HttpClient.php';

use Tests\TestCase;

$t = new TestCase();

// ------------------------------------------------------------------ Unitaires
require __DIR__ . '/Unit/UnitTests.php';
(new Tests\Unit\UnitTests($t))->executer();

// ------------------------------------------------------------------ Intégration
$dbHost = getenv('TEST_DB_HOST') ?: 'localhost';
$dbUser = getenv('TEST_DB_USER') ?: 'root';
$dbPass = getenv('TEST_DB_PASS') ?: '';
$dbName = getenv('TEST_DB_NAME') ?: 'gestion_stages_test';
$port = (int)(getenv('TEST_PORT') ?: 8099);

if (!preg_match('/_test$/', $dbName)) {
    fwrite(STDERR, "Par sécurité, le nom de la base de test doit se terminer par _test.\n");
    exit(1);
}

try {
    $serveur = new PDO("mysql:host=$dbHost;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $t->section('Intégration HTTP');
    $t->ignorer('MySQL indisponible : ' . $e->getMessage());
    exit($t->bilan());
}

$t->section('Préparation : base de test à partir de l\'ANCIEN schéma (données existantes)');
$serveur->exec("DROP DATABASE IF EXISTS `$dbName`");
$legacy = str_replace('gestion_stagiaires', $dbName, (string)file_get_contents($base . '/database/legacy/schema.sql'));
foreach (App\Support\SqlSplitter::decouper($legacy) as $requete) {
    $serveur->exec($requete);
}
$env = ['DB_HOST' => $dbHost, 'DB_USER' => $dbUser, 'DB_PASS' => $dbPass, 'DB_NAME' => $dbName];
$prefixeEnv = '';
foreach ($env as $k => $v) {
    $prefixeEnv .= $k . '=' . escapeshellarg($v) . ' ';
}
exec($prefixeEnv . 'php ' . escapeshellarg($base . '/bin/migrate.php') . ' 2>&1', $sortie, $code);
$t->verifier($code === 0, 'migrations appliquées sur une base existante', implode(' | ', $sortie));
exec($prefixeEnv . 'php ' . escapeshellarg($base . '/bin/migrate.php') . ' 2>&1', $sortie2, $code2);
$t->verifier($code2 === 0 && str_contains(implode(' ', $sortie2), 'aucune migration'), 'migrations rejouées sans effet (idempotence)');
exec($prefixeEnv . 'ADMIN_PASSWORD=Admin2026x php ' . escapeshellarg($base . '/bin/creer-admin.php') . ' admin 2>&1', $s3, $code3);
$t->verifier($code3 === 0, 'mot de passe administrateur défini (bin/creer-admin.php)');

$pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

// Faux serveur Gemini (aucun appel réel à Google pendant les tests)
$portGemini = $port + 1;
$modeGemini = sys_get_temp_dir() . '/gs_gemini_mode_' . getmypid();
$logGemini = sys_get_temp_dir() . '/gs_gemini_log_' . getmypid();
file_put_contents($modeGemini, 'ok');
file_put_contents($logGemini, '');
$mock = proc_open('exec env GEMINI_MOCK_MODE=' . escapeshellarg($modeGemini) . ' GEMINI_MOCK_LOG=' . escapeshellarg($logGemini)
    . ' php -S 127.0.0.1:' . $portGemini . ' ' . escapeshellarg(__DIR__ . '/Support/gemini_mock.php'),
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipesMock);

// Faux microservice de Deep Learning (aucune dépendance à Python / TensorFlow pendant les tests PHP)
$portMl = $port + 2;
$modeMl = sys_get_temp_dir() . '/gs_ml_mode_' . getmypid();
$logMl = sys_get_temp_dir() . '/gs_ml_log_' . getmypid();
$cacheIa = sys_get_temp_dir() . '/gs_test_cache_' . getmypid();
file_put_contents($modeMl, 'ok');
file_put_contents($logMl, '');
$mockMl = proc_open('exec env ML_MOCK_MODE=' . escapeshellarg($modeMl) . ' ML_MOCK_LOG=' . escapeshellarg($logMl)
    . ' php -S 127.0.0.1:' . $portMl . ' ' . escapeshellarg(__DIR__ . '/Support/ml_mock.php'),
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipesMockMl);

// Serveur PHP intégré sur la base de test
$uploads = sys_get_temp_dir() . '/gs_test_uploads_' . getmypid();
@mkdir($uploads, 0750, true);
$cmd = 'exec env ' . $prefixeEnv . 'APP_ENV=test UPLOAD_DIR=' . escapeshellarg($uploads) . ' LOGS_DIR=' . escapeshellarg($uploads) . ' ALLOWED_ORIGINS=http://localhost:4200 ALLOW_LOCALHOST_ANY_PORT=false FRONTEND_URL=http://localhost:4200 '
    . 'GEMINI_API_KEY=cle-de-test GEMINI_MODEL=gemini-test GEMINI_FALLBACK_MODELS=gemini-test GEMINI_MODEL_RAPIDE=gemini-test GEMINI_THINKING_LEVEL=aucun GEMINI_API_URL=http://127.0.0.1:' . $portGemini . '/v1beta '
    . 'ML_SERVICE_URL=http://127.0.0.1:' . $portMl . ' ML_SERVICE_TOKEN= CACHE_DIR=' . escapeshellarg($cacheIa) . ' '
    . 'php -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($base . '/public') . ' ' . escapeshellarg($base . '/public/index.php');
if (@fsockopen('127.0.0.1', $port) !== false) {
    fwrite(STDERR, "Le port $port est déjà utilisé : arrêtez le processus ou définissez TEST_PORT.\n");
    proc_terminate($mock);
    proc_terminate($mockMl);
    exit(1);
}
$processus = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', sys_get_temp_dir() . '/gs_test_server.log', 'w']], $pipes);
$pret = false;
for ($i = 0; $i < 50 && !$pret; $i++) {
    usleep(100000);
    $pret = @fsockopen('127.0.0.1', $port) !== false;
}
if (!$pret) {
    $t->verifier(false, 'démarrage du serveur PHP de test');
    exit($t->bilan());
}

try {
    require __DIR__ . '/Feature/ParcoursTests.php';
    (new Tests\Feature\ParcoursTests($t, "http://127.0.0.1:$port/api", $pdo, $uploads, $modeGemini, $logGemini, $modeMl, $logMl))->executer();
} catch (Throwable $e) {
    $t->verifier(false, 'exception pendant les tests : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    proc_terminate($processus);
    proc_close($processus);
    proc_terminate($mock);
    proc_close($mock);
    proc_terminate($mockMl);
    proc_close($mockMl);
    @unlink($modeGemini);
    @unlink($logGemini);
    @unlink($modeMl);
    @unlink($logMl);
    exec('rm -rf ' . escapeshellarg($cacheIa));
    exec('rm -rf ' . escapeshellarg($uploads));
}

exit($t->bilan());
