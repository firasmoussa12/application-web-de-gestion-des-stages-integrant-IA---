<?php

use App\Core\Env;

// Envoi d'emails (facultatif). Désactivé par défaut : le lien d'activation
// d'un encadreur est alors affiché à l'administrateur, qui le transmet.
return [
    'enabled' => Env::bool('MAIL_ENABLED', false),
    'host' => Env::get('MAIL_HOST', '127.0.0.1'),
    'port' => Env::int('MAIL_PORT', 1025),
    'username' => Env::get('MAIL_USERNAME', ''),
    'password' => Env::get('MAIL_PASSWORD', ''),
    'encryption' => Env::get('MAIL_ENCRYPTION', ''),
    'from' => Env::get('MAIL_FROM', 'no-reply@gestion-stages.local'),
    'from_name' => Env::get('MAIL_FROM_NAME', 'Gestion des stages'),
];
