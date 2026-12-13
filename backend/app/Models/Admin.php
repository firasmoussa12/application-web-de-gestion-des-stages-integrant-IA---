<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Admin extends Model
{
    protected static string $table = 'admins';

    public static function parIdentifiant(string $username): ?array
    {
        return self::un('SELECT id, username, password FROM admins WHERE username = ? LIMIT 1', [$username]);
    }

    public static function tousIds(): array
    {
        return array_map('intval', array_column(self::tous('SELECT id FROM admins ORDER BY id'), 'id'));
    }

    public static function hashMotDePasse(int $id): ?string
    {
        $v = self::valeur('SELECT password FROM admins WHERE id = ?', [$id]);
        return is_string($v) ? $v : null;
    }

    public static function changerMotDePasse(int $id, string $hash): void
    {
        self::executer('UPDATE admins SET password = ? WHERE id = ?', [$hash, $id]);
    }

    public static function creerOuMettreAJour(string $username, string $hash): string
    {
        $id = self::valeur('SELECT id FROM admins WHERE username = ?', [$username]);
        if ($id !== null) {
            self::changerMotDePasse((int)$id, $hash);
            return 'modifie';
        }
        self::inserer(['username' => $username, 'password' => $hash]);
        return 'cree';
    }
}
