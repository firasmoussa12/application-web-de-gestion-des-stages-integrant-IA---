<?php

use App\Core\Env;

// API Google Gemini. La clé reste côté serveur (backend/.env) : elle n'est
// jamais envoyée au navigateur ni versionnée. NE JAMAIS écrire la clé ici :
// on lit uniquement la variable GEMINI_API_KEY.
return [
    'api_key' => Env::get('GEMINI_API_KEY', ''),
    'model' => Env::get('GEMINI_MODEL', 'gemini-3.6-flash'),
    // Modèles essayés dans l'ordre si le modèle principal est saturé (429/503) ou introuvable (404)
    'fallback_models' => Env::get('GEMINI_FALLBACK_MODELS', ''),
    // Modèle rapide pour les étapes simples (exigences des sujets, explications) ; vide = modèle principal
    'fast_model' => Env::get('GEMINI_MODEL_RAPIDE', ''),
    'fast_thinking_level' => Env::get('GEMINI_THINKING_LEVEL_RAPIDE', 'minimal'),
    // Délai max de l'étape « explications » (facultative : un résumé factuel la remplace si elle échoue)
    'explanation_timeout' => Env::int('GEMINI_TIMEOUT_EXPLICATIONS', 30),
    'api_url' => Env::get('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    'timeout' => Env::int('GEMINI_TIMEOUT', 90),
    'temperature' => (float)Env::get('GEMINI_TEMPERATURE', '0.2'),
    // low | medium | high (modèles Gemini 3.x) ; vide = valeur par défaut du modèle
    'thinking_level' => Env::get('GEMINI_THINKING_LEVEL', 'low'),
    // Certificats racine pour HTTPS (utile sous XAMPP/Windows : erreur cURL 60)
    'ca_bundle' => Env::get('GEMINI_CA_BUNDLE', ''),
    'max_analyses_par_heure' => Env::int('GEMINI_MAX_ANALYSES_PAR_HEURE', 20),
];
