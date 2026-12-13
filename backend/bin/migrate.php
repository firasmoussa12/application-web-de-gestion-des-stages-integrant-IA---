<?php

// ============================================================
//  bin/migrate.php — exécute les migrations SQL non destructives
//     php bin/migrate.php            applique les migrations en attente
//     php bin/migrate.php --statut   liste les migrations
//
//  - crée la base si elle n'existe pas (aucune réinitialisation) ;
//  - chaque fichier de database/migrations est appliqué UNE fois
//    (table « migrations ») ; les fichiers sont en plus idempotents ;
//  - aucune table ni donnée existante n'est supprimée.
// ============================================================

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Support\SqlSplitter;

$c = Config::get('database');
try {
    $serveur = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $c['host'], $c['port']), (string)$c['user'], (string)$c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $nom = str_replace('`', '', (string)$c['name']);
    $serveur->exec("CREATE DATABASE IF NOT EXISTS `$nom` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $nom), (string)$c['user'], (string)$c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    fwrite(STDERR, "Connexion MySQL impossible : {$e->getMessage()}\nVérifiez DB_HOST / DB_USER / DB_PASS dans backend/.env et que MySQL est démarré.\n");
    exit(1);
}

$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  fichier VARCHAR(190) NOT NULL UNIQUE,
  executee_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$faites = array_column($pdo->query('SELECT fichier FROM migrations')->fetchAll(), 'fichier');
$fichiers = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($fichiers);

if (in_array('--statut', $argv, true)) {
    foreach ($fichiers as $f) {
        printf("  [%s] %s\n", in_array(basename($f), $faites, true) ? 'x' : ' ', basename($f));
    }
    exit(0);
}

$appliquees = 0;
foreach ($fichiers as $f) {
    $nomFichier = basename($f);
    if (in_array($nomFichier, $faites, true)) {
        continue;
    }
    echo "→ $nomFichier\n";
    foreach (SqlSplitter::decouper((string)file_get_contents($f)) as $requete) {
        try {
            $pdo->exec($requete);
        } catch (PDOException $e) {
            fwrite(STDERR, "  ÉCHEC : {$e->getMessage()}\n  Requête : " . mb_substr(preg_replace('/\s+/', ' ', $requete), 0, 200) . "\n");
            fwrite(STDERR, "Migration interrompue : corrigez puis relancez (les étapes déjà faites sont idempotentes).\n");
            exit(1);
        }
    }
    $pdo->prepare('INSERT INTO migrations (fichier) VALUES (?)')->execute([$nomFichier]);
    $appliquees++;
}
echo $appliquees === 0 ? "Base à jour : aucune migration en attente.\n" : "$appliquees migration(s) appliquée(s).\n";
