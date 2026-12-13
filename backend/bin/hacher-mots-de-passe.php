<?php

// ============================================================
//  bin/hacher-mots-de-passe.php — hache les anciens mots de passe
//  stockés en clair (admins, stagiaires, encadreurs). Sans danger
//  si relancé. (Ex-migrate_passwords.php.)
// ============================================================

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Services\PasswordService;

$pdo = Database::connexion();
$total = 0;
foreach (['admins', 'stagiaires', 'encadreurs'] as $table) {
    $lignes = $pdo->query("SELECT id, password FROM $table WHERE password IS NOT NULL")->fetchAll();
    $maj = $pdo->prepare("UPDATE $table SET password = ? WHERE id = ?");
    $n = 0;
    foreach ($lignes as $l) {
        $info = password_get_info((string)$l['password']);
        if (empty($info['algo']) && (string)$l['password'] !== '') {
            $maj->execute([PasswordService::hacher((string)$l['password']), (int)$l['id']]);
            $n++;
        }
    }
    echo "$table : $n mot(s) de passe haché(s) sur " . count($lignes) . PHP_EOL;
    $total += $n;
}
echo "Terminé ($total au total)." . PHP_EOL;
