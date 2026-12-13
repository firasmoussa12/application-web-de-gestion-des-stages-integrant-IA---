<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Reunion extends Model
{
    protected static string $table = 'reunions';

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'encadreurId' => (int)$r['encadreur_id'],
            'encadreurNom' => isset($r['e_prenom']) ? trim($r['e_prenom'] . ' ' . $r['e_nom']) : null,
            'stagiaireId' => (int)$r['stagiaire_id'],
            'stagiaireNom' => isset($r['s_prenom']) ? trim($r['s_prenom'] . ' ' . $r['s_nom']) : null,
            'titre' => $r['titre'],
            'ordreDuJour' => $r['ordre_du_jour'],
            'debut' => $r['debut'],
            'dureeMinutes' => (int)$r['duree_minutes'],
            'lieu' => $r['lieu'],
            'lienVisio' => $r['lien_visio'],
            'statut' => $r['statut'],
            'motifAnnulation' => $r['motif_annulation'],
            'compteRendu' => $r['compte_rendu'],
            'passee' => strtotime((string)$r['debut']) < time(),
            'creeLe' => $r['created_at'],
            'modifieLe' => $r['updated_at'],
        ];
    }

    private const SELECT = 'SELECT r.*, s.prenom AS s_prenom, s.nom AS s_nom, e.prenom AS e_prenom, e.nom AS e_nom
        FROM reunions r JOIN stagiaires s ON s.id = r.stagiaire_id JOIN encadreurs e ON e.id = r.encadreur_id';

    public static function pour(string $role, int $id, ?int $stagiaireId = null): array
    {
        $where = match ($role) {
            'encadreur' => 'r.encadreur_id = ?',
            'stagiaire' => 'r.stagiaire_id = ?',
            default => '1 = 1',
        };
        $params = $role === 'admin' ? [] : [$id];
        if ($stagiaireId !== null) {
            $where .= ' AND r.stagiaire_id = ?';
            $params[] = $stagiaireId;
        }
        return array_map([self::class, 'versApi'], self::tous(self::SELECT . " WHERE $where ORDER BY r.debut DESC LIMIT 500", $params));
    }

    public static function detailApi(int $id): ?array
    {
        $r = self::un(self::SELECT . ' WHERE r.id = ?', [$id]);
        return $r ? self::versApi($r) : null;
    }

    public static function prochaines(string $role, int $id, int $limite = 5): array
    {
        $col = $role === 'encadreur' ? 'r.encadreur_id' : 'r.stagiaire_id';
        return array_map([self::class, 'versApi'], self::tous(
            self::SELECT . " WHERE $col = ? AND r.statut = 'planifiee' AND r.debut >= NOW() - INTERVAL 1 HOUR ORDER BY r.debut LIMIT " . (int)$limite,
            [$id]
        ));
    }
}
