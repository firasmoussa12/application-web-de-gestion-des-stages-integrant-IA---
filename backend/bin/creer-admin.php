<?php

// ============================================================
//  bin/creer-admin.php — crée un administrateur ou change son mot de passe
//     php bin/creer-admin.php admin
//  Le mot de passe est demandé au clavier (jamais en argument).
//  (Variable ADMIN_PASSWORD acceptée pour les scripts d'installation.)
// ============================================================

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Models\Admin;
use App\Services\PasswordService;
use App\Validators\Validator;

$identifiant = trim($argv[1] ?? '');
if (!preg_match('/^[A-Za-z0-9._@\-]{3,100}$/', $identifiant)) {
    fwrite(STDERR, "Usage : php bin/creer-admin.php <identifiant>\n");
    exit(1);
}

function lireMotDePasse(string $invite): string
{
    echo $invite;
    if (DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        system('stty -echo');
        $mdp = trim((string)fgets(STDIN));
        system('stty echo');
        echo PHP_EOL;
        return $mdp;
    }
    return trim((string)fgets(STDIN));
}

$mdp = getenv('ADMIN_PASSWORD') ?: lireMotDePasse('Nouveau mot de passe : ');
$confirmation = getenv('ADMIN_PASSWORD') ?: lireMotDePasse('Confirmation : ');
if (!hash_equals($mdp, $confirmation)) {
    fwrite(STDERR, "Les mots de passe ne correspondent pas.\n");
    exit(1);
}
if ($err = Validator::erreurMotDePasse($mdp)) {
    fwrite(STDERR, $err . "\n");
    exit(1);
}
$resultat = Admin::creerOuMettreAJour($identifiant, PasswordService::hacher($mdp));
echo $resultat === 'cree' ? "Administrateur « $identifiant » créé.\n" : "Mot de passe de « $identifiant » mis à jour.\n";
