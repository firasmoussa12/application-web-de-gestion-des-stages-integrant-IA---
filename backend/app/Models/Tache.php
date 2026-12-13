<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Tache extends Model
{
    protected static string $table = 'taches';

    public const STATUTS = ['a_faire', 'en_cours', 'en_attente_validation', 'a_corriger', 'terminee'];
    public const PRIORITES = ['basse', 'moyenne', 'haute', 'critique'];

    public static function versApi(array $r): array
    {
        $enRetard = $r['date_limite'] !== null && $r['statut'] !== 'terminee' && $r['date_limite'] < date('Y-m-d');
        return [
            'id' => (int)$r['id'],
            'stagiaireId' => (int)$r['stagiaire_id'],
            'stagiaireNom' => isset($r['s_prenom']) ? trim($r['s_prenom'] . ' ' . $r['s_nom']) : null,
            'encadreurId' => $r['encadreur_id'] !== null ? (int)$r['encadreur_id'] : null,
            'etapeId' => $r['etape_id'] !== null ? (int)$r['etape_id'] : null,
            'etapeTitre' => $r['etape_titre'] ?? null,
            'titre' => $r['titre'],
            'description' => $r['description'],
            'objectifs' => $r['objectifs'],
            'dateLimite' => $r['date_limite'],
            'priorite' => $r['priorite'],
            'statut' => $r['statut'],
            'enRetard' => $enRetard,
            'dateSoumission' => $r['date_soumission'],
            'dateValidation' => $r['date_validation'],
            'nbCommentaires' => (int)($r['nb_commentaires'] ?? 0),
            'creeLe' => $r['created_at'],
            'modifieLe' => $r['updated_at'],
        ];
    }

    private const SELECT = 'SELECT t.*, s.prenom AS s_prenom, s.nom AS s_nom, et.titre AS etape_titre,
            (SELECT COUNT(*) FROM tache_commentaires c WHERE c.tache_id = t.id) AS nb_commentaires
        FROM taches t JOIN stagiaires s ON s.id = t.stagiaire_id LEFT JOIN sujet_etapes et ON et.id = t.etape_id';

    public static function deStagiaire(int $stagiaireId): array
    {
        return array_map([self::class, 'versApi'], self::tous(self::SELECT . ' WHERE t.stagiaire_id = ? ORDER BY t.date_limite IS NULL, t.date_limite, t.id', [$stagiaireId]));
    }

    /** @param int[] $stagiaireIds */
    public static function deStagiaires(array $stagiaireIds): array
    {
        if ($stagiaireIds === []) {
            return [];
        }
        return array_map([self::class, 'versApi'], self::tous(
            self::SELECT . ' WHERE t.stagiaire_id IN (' . self::marqueurs($stagiaireIds) . ') ORDER BY t.date_limite IS NULL, t.date_limite, t.id',
            array_values($stagiaireIds)
        ));
    }

    public static function detailApi(int $id): ?array
    {
        $r = self::un(self::SELECT . ' WHERE t.id = ?', [$id]);
        return $r ? self::versApi($r) : null;
    }

    /**
     * Compteurs par statut pour un ensemble de stagiaires.
     * @return array{total:int, terminees:int, en_retard:int, en_attente_validation:int, par_statut: array<string,int>}
     */
    public static function compteurs(array $stagiaireIds): array
    {
        $res = ['total' => 0, 'terminees' => 0, 'en_retard' => 0, 'en_attente_validation' => 0, 'par_statut' => array_fill_keys(self::STATUTS, 0)];
        if ($stagiaireIds === []) {
            return $res;
        }
        $lignes = self::tous(
            "SELECT statut, COUNT(*) AS n, SUM(date_limite IS NOT NULL AND date_limite < CURDATE() AND statut <> 'terminee') AS retard
             FROM taches WHERE stagiaire_id IN (" . self::marqueurs($stagiaireIds) . ') GROUP BY statut',
            array_values($stagiaireIds)
        );
        foreach ($lignes as $l) {
            $n = (int)$l['n'];
            $res['total'] += $n;
            $res['par_statut'][$l['statut']] = $n;
            $res['en_retard'] += (int)$l['retard'];
        }
        $res['terminees'] = $res['par_statut']['terminee'];
        $res['en_attente_validation'] = $res['par_statut']['en_attente_validation'];
        return $res;
    }

    /** Échéances à venir (calendrier). */
    public static function echeances(array $stagiaireIds, int $jours = 60): array
    {
        if ($stagiaireIds === []) {
            return [];
        }
        return array_map([self::class, 'versApi'], self::tous(
            self::SELECT . " WHERE t.stagiaire_id IN (" . self::marqueurs($stagiaireIds) . ")
              AND t.date_limite IS NOT NULL AND t.statut <> 'terminee' AND t.date_limite <= CURDATE() + INTERVAL $jours DAY
              ORDER BY t.date_limite LIMIT 100",
            array_values($stagiaireIds)
        ));
    }
}
