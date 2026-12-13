<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class HistoriqueActivite extends Model
{
    protected static string $table = 'historique_activites';

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'acteurRole' => $r['acteur_role'],
            'acteurId' => $r['acteur_id'] !== null ? (int)$r['acteur_id'] : null,
            'acteurNom' => $r['acteur_nom'],
            'action' => $r['action'],
            'description' => $r['description'],
            'cibleType' => $r['cible_type'],
            'cibleId' => $r['cible_id'] !== null ? (int)$r['cible_id'] : null,
            'stagiaireId' => $r['stagiaire_id'] !== null ? (int)$r['stagiaire_id'] : null,
            'sensible' => (bool)$r['sensible'],
            'ip' => $r['ip'] ?? null,
            'date' => $r['created_at'],
        ];
    }

    public static function deStagiaire(int $stagiaireId, int $limite = 50): array
    {
        $lignes = self::tous(
            'SELECT id, acteur_role, acteur_id, acteur_nom, action, description, cible_type, cible_id, stagiaire_id, sensible, created_at
             FROM historique_activites WHERE stagiaire_id = ? AND sensible = 0 ORDER BY id DESC LIMIT ' . (int)$limite,
            [$stagiaireId]
        );
        return array_map([self::class, 'versApi'], $lignes);
    }

    public static function journal(?string $action, ?string $role, bool $sensiblesSeulement, int $limite = 300): array
    {
        $where = [];
        $params = [];
        if ($action) {
            $where[] = 'action = ?';
            $params[] = $action;
        }
        if ($role) {
            $where[] = 'acteur_role = ?';
            $params[] = $role;
        }
        if ($sensiblesSeulement) {
            $where[] = 'sensible = 1';
        }
        $sql = 'SELECT * FROM historique_activites' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT ' . (int)$limite;
        return array_map([self::class, 'versApi'], self::tous($sql, $params));
    }

    public static function actions(): array
    {
        return array_column(self::tous('SELECT DISTINCT action FROM historique_activites ORDER BY action'), 'action');
    }
}
