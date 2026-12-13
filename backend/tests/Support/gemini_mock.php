<?php

// ============================================================
//  Faux serveur de l'API Gemini (generateContent) pour les tests.
//  php -S 127.0.0.1:<port> tests/Support/gemini_mock.php
//
//  Reproduit le format réel des requêtes/réponses de Google :
//  POST /v1beta/models/{modele}:generateContent, en-tête x-goog-api-key,
//  réponse { candidates: [ { content: { parts: [ { text } ] }, finishReason } ] }
//  et les erreurs { error: { code, message, status } }.
//  Le mode (ok, quota, panne, json_invalide, hallucination, bloque) est lu
//  dans le fichier GEMINI_MOCK_MODE ; chaque requête est journalisée dans
//  GEMINI_MOCK_LOG pour vérifier ce qui a été transmis (anonymisation…).
// ============================================================

declare(strict_types=1);

$mode = trim((string)@file_get_contents((string)getenv('GEMINI_MOCK_MODE'))) ?: 'ok';
$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$brut = (string)file_get_contents('php://input');
$cle = $_SERVER['HTTP_X_GOOG_API_KEY'] ?? '';
file_put_contents((string)getenv('GEMINI_MOCK_LOG'), json_encode(['uri' => $_SERVER['REQUEST_URI'] ?? '', 'cle' => $cle, 'corps' => $brut], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);

header('Content-Type: application/json');
function erreur(int $code, string $status, string $message): never
{
    http_response_code($code);
    echo json_encode(['error' => ['code' => $code, 'message' => $message, 'status' => $status]]);
    exit;
}
function texte(string $t, string $fin = 'STOP'): never
{
    echo json_encode(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $t]]], 'finishReason' => $fin]], 'usageMetadata' => ['totalTokenCount' => 100]], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!preg_match('#^/v1beta/models/([A-Za-z0-9.\-_]+):generateContent$#', $uri)) {
    erreur(404, 'NOT_FOUND', 'models/x is not found');
}
if ($cle !== 'cle-de-test') {
    erreur(400, 'INVALID_ARGUMENT', 'API key not valid. Please pass a valid API key.');
}
$req = json_decode($brut, true);
if (!is_array($req) || ($req['generationConfig']['responseMimeType'] ?? '') !== 'application/json' || empty($req['generationConfig']['responseSchema'])) {
    erreur(400, 'INVALID_ARGUMENT', 'Invalid request');
}
match ($mode) {
    'quota' => erreur(429, 'RESOURCE_EXHAUSTED', 'Quota exceeded'),
    'panne' => erreur(503, 'UNAVAILABLE', 'The model is overloaded'),
    'json_invalide' => texte('{"est_cv": true, "competences": [ coupé'),
    'bloque' => (function () { echo json_encode(['promptFeedback' => ['blockReason' => 'SAFETY']]); exit; })(),
    default => null,
};

$consignes = (string)($req['systemInstruction']['parts'][0]['text'] ?? '');
$contenu = (string)($req['contents'][0]['parts'][0]['text'] ?? '');
$referentiel = ['Angular', 'TypeScript', 'PHP', 'MySQL', 'Python', 'MQTT', 'Docker', 'Git', 'Java', 'TensorFlow', 'SQL', 'Linux', 'React'];

if (str_contains($consignes, 'expert en recrutement')) {
    // ---- Étape 1 : profil (compétences réellement présentes dans le texte reçu)
    $comp = [];
    foreach ($referentiel as $k) {
        if (preg_match('/\b' . preg_quote($k, '/') . '\b/i', $contenu)) {
            $comp[] = ['nom' => $k, 'categorie' => in_array($k, ['PHP', 'Python', 'Java', 'TypeScript', 'SQL'], true) ? 'langage' : 'outil', 'niveau' => 70, 'preuve' => "Cité dans le CV"];
        }
    }
    if ($mode === 'hallucination') {
        $comp[] = ['nom' => 'Kubernetes', 'categorie' => 'outil', 'niveau' => 90, 'preuve' => 'inventé'];
        $comp[] = ['nom' => 'Rust', 'categorie' => 'langage', 'niveau' => 90, 'preuve' => 'inventé'];
        $comp[] = ['nom' => 'Scala', 'categorie' => 'langage', 'niveau' => 90, 'preuve' => 'inventé'];
        $comp[] = ['nom' => 'Haskell', 'categorie' => 'langage', 'niveau' => 'beaucoup', 'preuve' => 'inventé'];
        $comp[] = ['nom' => 'Erlang', 'categorie' => 'inconnue', 'niveau' => 900, 'preuve' => 'inventé'];
        $comp[] = ['nom' => 'Elixir', 'categorie' => 'langage', 'niveau' => 90, 'preuve' => 'inventé'];
    }
    texte(json_encode([
        'est_cv' => $comp !== [],
        'resume' => 'Profil de développeur web orienté IoT, avec des projets Angular et PHP.',
        'domaine_principal' => 'Développement web',
        'niveau' => $mode === 'hallucination' ? 'Expert absolu' : 'Intermédiaire',
        'annees_experience' => 1,
        'competences' => $comp,
        'experiences' => [['intitule' => 'Stage développeur web', 'organisation' => 'Entreprise', 'periode' => '2025', 'description' => 'API REST PHP et Angular']],
        'formations' => [['diplome' => 'Licence génie informatique', 'etablissement' => 'Faculté des sciences', 'periode' => '2023-2026']],
        'langues' => [['langue' => 'Anglais', 'niveau' => 'B2']],
        'soft_skills' => ['Autonomie'],
        'points_a_verifier' => [],
    ], JSON_UNESCAPED_UNICODE));
}

// ---- Étape 2 : exigences structurées des sujets (aucun score)
if (str_contains($consignes, 'Pour CHAQUE sujet de stage fourni')) {
    $sujets = json_decode(trim(substr($contenu, (int)strpos($contenu, '['))), true) ?: [];
    $res = [];
    foreach ($sujets as $s) {
        $lus = array_values(array_filter($referentiel, fn($k) => preg_match('/\b' . preg_quote($k, '/') . '\b/i', $s['titre'] . ' ' . $s['description'])));
        $res[] = [
            'sujet_id' => $s['sujet_id'],
            'competences' => $s['competences_declarees'] ?: $lus,
            'experiences_attendues' => ['application web', 'API REST'],
            'formations_attendues' => ['informatique'],
        ];
    }
    if ($mode === 'hallucination') {
        $res[] = ['sujet_id' => 999999, 'competences' => ['Rust'], 'experiences_attendues' => [], 'formations_attendues' => []];
    }
    texte(json_encode(['sujets' => $res], JSON_UNESCAPED_UNICODE));
}

// ---- Étape 4 : explication des recommandations (les scores ne doivent pas changer)
preg_match('/Sujets recommandés[^\n]*:\s*(\[.*\])\s*$/s', $contenu, $m);
$sujets = json_decode($m[1] ?? '[]', true) ?: [];
$expl = [];
foreach ($sujets as $s) {
    $expl[] = [
        'sujet_id' => $s['sujet_id'],
        'justification' => 'Le profil maîtrise ' . (implode(', ', $s['competences_communes']) ?: 'peu des compétences') . ' exigées par « ' . $s['titre'] . ' » (score ' . $s['score'] . ' %).',
    ];
}
if ($mode === 'hallucination') {
    $expl[] = ['sujet_id' => 999999, 'justification' => 'Sujet inventé, score 100 %'];
}
texte(json_encode(['synthese' => 'Profil adapté aux sujets web et data.', 'explications' => $expl], JSON_UNESCAPED_UNICODE));
