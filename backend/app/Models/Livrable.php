<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Livrable extends Model
{
    protected static string $table = 'livrables';

    public const STATUTS = ['depose', 'valide', 'refuse', 'modifications_demandees'];

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'stagiaireId' => (int)$r['stagiaire_id'],
            'stagiaireNom' => isset($r['s_prenom']) ? trim($r['s_prenom'] . ' ' . $r['s_nom']) : null,
            'type' => $r['type'],
            'version' => (int)$r['version'],
            'nomOriginal' => $r['nom_original'],
            'extension' => strtolower(pathinfo((string)$r['fichier'], PATHINFO_EXTENSION)),
            'taille' => $r['taille'] !== null ? (int)$r['taille'] : null,
            'commentaire' => $r['commentaire'],
            'statut' => $r['statut'],
            'observations' => $r['observations'],
            'justification' => $r['justification'],
            'traitePar' => $r['traite_par'] !== null ? (int)$r['traite_par'] : null,
            'traiteParNom' => isset($r['e_prenom']) ? trim($r['e_prenom'] . ' ' . $r['e_nom']) : null,
            'traiteLe' => $r['traite_le'],
            'deposeLe' => $r['created_at'],
        ];
    }

    private const SELECT = 'SELECT l.*, s.prenom AS s_prenom, s.nom AS s_nom, e.prenom AS e_prenom, e.nom AS e_nom
        FROM livrables l JOIN stagiaires s ON s.id = l.stagiaire_id LEFT JOIN encadreurs e ON e.id = l.traite_par';

    public static function deStagiaire(int $stagiaireId): array
    {
        return array_map([self::class, 'versApi'], self::tous(self::SELECT . ' WHERE l.stagiaire_id = ? ORDER BY l.type, l.version DESC', [$stagiaireId]));
    }

    public static function deStagiaires(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        return array_map([self::class, 'versApi'], self::tous(
            self::SELECT . ' WHERE l.stagiaire_id IN (' . self::marqueurs($ids) . ') ORDER BY l.created_at DESC, l.id DESC',
            array_values($ids)
        ));
    }

    public static function tousAvecStagiaire(): array
    {
        return array_map([self::class, 'versApi'], self::tous(self::SELECT . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 1000'));
    }

    /** @return string[] chemins de toutes les versions (suppression du compte). */
    public static function fichiersDe(int $stagiaireId): array
    {
        return array_column(self::tous('SELECT fichier FROM livrables WHERE stagiaire_id = ?', [$stagiaireId]), 'fichier');
    }

    public static function prochaineVersion(int $stagiaireId, string $type): int
    {
        return 1 + (int)self::valeur('SELECT COALESCE(MAX(version), 0) FROM livrables WHERE stagiaire_id = ? AND type = ?', [$stagiaireId, $type]);
    }

    /** Compteurs (dernières versions uniquement pour « en attente »). */
    public static function compteurs(array $ids): array
    {
        if ($ids === []) {
            return ['recus' => 0, 'en_attente' => 0, 'valides' => 0];
        }
        $in = self::marqueurs($ids);
        $recus = (int)self::valeur("SELECT COUNT(*) FROM livrables WHERE stagiaire_id IN ($in)", array_values($ids));
        $r = self::un(
            "SELECT SUM(l.statut = 'depose') AS attente, SUM(l.statut = 'valide') AS valides
             FROM livrables l
             WHERE l.stagiaire_id IN ($in)
               AND l.version = (SELECT MAX(l2.version) FROM livrables l2 WHERE l2.stagiaire_id = l.stagiaire_id AND l2.type = l.type)",
            array_values($ids)
        );
        return ['recus' => $recus, 'en_attente' => (int)($r['attente'] ?? 0), 'valides' => (int)($r['valides'] ?? 0)];
    }
}
