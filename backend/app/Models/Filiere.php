<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Filiere extends Model
{
    protected static string $table = 'filieres';

    public static function versApi(array $r): array
    {
        return ['id' => (int)$r['id'], 'nom' => $r['nom'], 'niveau' => $r['niveau']];
    }

    public static function liste(): array
    {
        return array_map([self::class, 'versApi'], self::tous('SELECT id, nom, niveau FROM filieres ORDER BY nom, niveau'));
    }

    public static function doublon(string $nom, string $niveau, int $ignorerId = 0): bool
    {
        return self::valeur(
            'SELECT id FROM filieres WHERE LOWER(nom) = LOWER(?) AND LOWER(niveau) = LOWER(?) AND id <> ?',
            [$nom, $niveau, $ignorerId]
        ) !== null;
    }

    public static function nbStagiaires(int $id): int
    {
        return (int)self::valeur('SELECT COUNT(*) FROM stagiaires WHERE filiere_id = ?', [$id]);
    }
}
