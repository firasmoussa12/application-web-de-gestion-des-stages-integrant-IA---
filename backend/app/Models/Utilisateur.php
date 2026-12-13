<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Résolution des noms des participants (role, id) — avec cache de requête. */
final class Utilisateur extends Model
{
    protected static string $table = 'admins';
    private static array $cache = [];

    public static function nom(string $role, int $id): string
    {
        $cle = "$role:$id";
        if (isset(self::$cache[$cle])) {
            return self::$cache[$cle];
        }
        $nom = match ($role) {
            'admin' => 'Administration',
            'encadreur' => Encadreur::nomComplet($id),
            'stagiaire' => Stagiaire::nomComplet($id),
            default => 'Système',
        };
        return self::$cache[$cle] = $nom;
    }
}
