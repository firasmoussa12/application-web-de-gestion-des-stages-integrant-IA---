<?php

use App\Core\Env;

$base = dirname(__DIR__);

return [
    'name' => 'Gestion des stages',
    // production | development | test
    'env' => Env::get('APP_ENV', 'production'),
    'frontend_url' => rtrim((string)Env::get('FRONTEND_URL', 'http://localhost:4200'), '/'),
    // Dossier PRIVÉ des fichiers déposés (jamais servi directement par Apache)
    'upload_dir' => Env::get('UPLOAD_DIR', $base . '/storage/uploads'),
    // Ancien emplacement (avant la migration MVC) : lu en repli pour les fichiers existants
    'legacy_upload_dirs' => [$base . '/uploads'],
    'logs_dir' => Env::get('LOGS_DIR', $base . '/storage/logs'),
    // Cache de l'IA (exigences des sujets extraites par Gemini)
    'cache_dir' => Env::get('CACHE_DIR', $base . '/storage/cache'),
    'base_path' => $base,
];
