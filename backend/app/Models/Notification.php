<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Notification extends Model
{
    protected static string $table = 'notifications';

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'type' => $r['type'],
            'titre' => $r['titre'],
            'message' => $r['message'],
            'lien' => $r['lien'],
            'lue' => $r['lu_le'] !== null,
            'creeLe' => $r['created_at'],
        ];
    }

    public static function pour(array $u, int $limite = 50): array
    {
        return array_map([self::class, 'versApi'], self::tous(
            'SELECT * FROM notifications WHERE destinataire_role = ? AND destinataire_id = ? ORDER BY id DESC LIMIT ' . (int)$limite,
            [$u['role'], $u['id']]
        ));
    }

    public static function nonLues(array $u): int
    {
        return (int)self::valeur('SELECT COUNT(*) FROM notifications WHERE destinataire_role = ? AND destinataire_id = ? AND lu_le IS NULL', [$u['role'], $u['id']]);
    }

    public static function appartientA(int $id, array $u): bool
    {
        return self::valeur('SELECT 1 FROM notifications WHERE id = ? AND destinataire_role = ? AND destinataire_id = ?', [$id, $u['role'], $u['id']]) !== null;
    }

    public static function marquerLue(int $id): void
    {
        self::executer('UPDATE notifications SET lu_le = COALESCE(lu_le, NOW()) WHERE id = ?', [$id]);
    }

    public static function marquerToutesLues(array $u): int
    {
        return self::executer('UPDATE notifications SET lu_le = NOW() WHERE destinataire_role = ? AND destinataire_id = ? AND lu_le IS NULL', [$u['role'], $u['id']]);
    }

    public static function supprimerDe(string $role, int $id): void
    {
        self::executer('DELETE FROM notifications WHERE destinataire_role = ? AND destinataire_id = ?', [$role, $id]);
    }
}
