<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Message extends Model
{
    protected static string $table = 'messages';

    public static function versApi(array $r, array $moi): array
    {
        return [
            'id' => (int)$r['id'],
            'expediteur' => ['role' => $r['expediteur_role'], 'id' => (int)$r['expediteur_id']],
            'destinataire' => ['role' => $r['destinataire_role'], 'id' => (int)$r['destinataire_id']],
            'deMoi' => $r['expediteur_role'] === $moi['role'] && (int)$r['expediteur_id'] === (int)$moi['id'],
            'contenu' => $r['contenu'],
            'pieceJointe' => $r['piece_jointe'] !== null ? ['nom' => $r['piece_jointe_nom'] ?? 'piece-jointe'] : null,
            'luLe' => $r['lu_le'],
            'envoyeLe' => $r['created_at'],
        ];
    }

    /** Conversation entre l'utilisateur et un interlocuteur (ordre chronologique). */
    public static function conversation(array $moi, string $role, int $id, int $limite = 200): array
    {
        $lignes = self::tous(
            'SELECT * FROM messages
             WHERE (expediteur_role = ? AND expediteur_id = ? AND destinataire_role = ? AND destinataire_id = ?)
                OR (expediteur_role = ? AND expediteur_id = ? AND destinataire_role = ? AND destinataire_id = ?)
             ORDER BY id DESC LIMIT ' . (int)$limite,
            [$moi['role'], $moi['id'], $role, $id, $role, $id, $moi['role'], $moi['id']]
        );
        return array_reverse(array_map(fn($r) => self::versApi($r, $moi), $lignes));
    }

    public static function marquerLus(array $moi, string $role, int $id): void
    {
        self::executer(
            'UPDATE messages SET lu_le = NOW()
             WHERE destinataire_role = ? AND destinataire_id = ? AND expediteur_role = ? AND expediteur_id = ? AND lu_le IS NULL',
            [$moi['role'], $moi['id'], $role, $id]
        );
    }

    public static function nonLus(array $moi): int
    {
        return (int)self::valeur(
            'SELECT COUNT(*) FROM messages WHERE destinataire_role = ? AND destinataire_id = ? AND lu_le IS NULL',
            [$moi['role'], $moi['id']]
        );
    }

    /** Non lus et dernier message par interlocuteur. */
    public static function resumeParInterlocuteur(array $moi): array
    {
        $lignes = self::tous(
            'SELECT
                CASE WHEN expediteur_role = ? AND expediteur_id = ? THEN destinataire_role ELSE expediteur_role END AS role,
                CASE WHEN expediteur_role = ? AND expediteur_id = ? THEN destinataire_id ELSE expediteur_id END AS uid,
                MAX(id) AS dernier_id,
                SUM(destinataire_role = ? AND destinataire_id = ? AND lu_le IS NULL) AS non_lus
             FROM messages
             WHERE (expediteur_role = ? AND expediteur_id = ?) OR (destinataire_role = ? AND destinataire_id = ?)
             GROUP BY role, uid',
            [$moi['role'], $moi['id'], $moi['role'], $moi['id'], $moi['role'], $moi['id'], $moi['role'], $moi['id'], $moi['role'], $moi['id']]
        );
        $res = [];
        foreach ($lignes as $l) {
            $dernier = self::trouver((int)$l['dernier_id']);
            $res[$l['role'] . ':' . $l['uid']] = [
                'nonLus' => (int)$l['non_lus'],
                'dernier' => $dernier ? self::versApi($dernier, $moi) : null,
            ];
        }
        return $res;
    }

    public static function supprimerParticipant(string $role, int $id): void
    {
        self::executer('DELETE FROM messages WHERE (expediteur_role = ? AND expediteur_id = ?) OR (destinataire_role = ? AND destinataire_id = ?)', [$role, $id, $role, $id]);
    }

    /** @return string[] pièces jointes d'un participant (nettoyage des fichiers). */
    public static function piecesJointesDe(string $role, int $id): array
    {
        return array_column(self::tous(
            'SELECT piece_jointe FROM messages WHERE piece_jointe IS NOT NULL AND ((expediteur_role = ? AND expediteur_id = ?) OR (destinataire_role = ? AND destinataire_id = ?))',
            [$role, $id, $role, $id]
        ), 'piece_jointe');
    }
}
