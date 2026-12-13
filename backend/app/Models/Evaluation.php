<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Evaluation extends Model
{
    protected static string $table = 'evaluations';

    /** Critères (colonne => libellé), notés sur 20. */
    public const CRITERES = [
        'qualite_technique' => 'Qualité technique',
        'respect_delais' => 'Respect des délais',
        'autonomie' => 'Autonomie',
        'communication' => 'Communication',
        'assiduite' => 'Assiduité',
        'qualite_rapport' => 'Qualité du rapport',
        'qualite_projet' => 'Qualité du projet réalisé',
        'atteinte_objectifs' => 'Atteinte des objectifs',
    ];

    /** Nom camelCase utilisé par l'API pour chaque critère. */
    public static function cleApi(string $colonne): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $colonne))));
    }

    public static function versApi(array $r): array
    {
        $criteres = [];
        foreach (self::CRITERES as $col => $libelle) {
            $criteres[self::cleApi($col)] = (float)$r[$col];
        }
        return [
            'id' => (int)$r['id'],
            'stagiaireId' => (int)$r['stagiaire_id'],
            'stagiaireNom' => isset($r['s_prenom']) ? trim($r['s_prenom'] . ' ' . $r['s_nom']) : null,
            'encadreurId' => $r['encadreur_id'] !== null ? (int)$r['encadreur_id'] : null,
            'encadreurNom' => isset($r['e_prenom']) ? trim($r['e_prenom'] . ' ' . $r['e_nom']) : null,
            'type' => $r['type'],
            'criteres' => $criteres,
            'noteGlobale' => (float)$r['note_globale'],
            'appreciation' => $r['appreciation'],
            'recommandations' => $r['recommandations'],
            'publiee' => (bool)$r['publiee'],
            'publieeLe' => $r['publiee_le'],
            'creeLe' => $r['created_at'],
            'modifieLe' => $r['updated_at'],
        ];
    }

    private const SELECT = 'SELECT ev.*, s.prenom AS s_prenom, s.nom AS s_nom, e.prenom AS e_prenom, e.nom AS e_nom
        FROM evaluations ev JOIN stagiaires s ON s.id = ev.stagiaire_id LEFT JOIN encadreurs e ON e.id = ev.encadreur_id';

    public static function deStagiaire(int $stagiaireId, bool $publieesSeulement): array
    {
        $sql = self::SELECT . ' WHERE ev.stagiaire_id = ?' . ($publieesSeulement ? ' AND ev.publiee = 1' : '') . ' ORDER BY ev.created_at DESC, ev.id DESC';
        return array_map([self::class, 'versApi'], self::tous($sql, [$stagiaireId]));
    }

    public static function detailApi(int $id): ?array
    {
        $r = self::un(self::SELECT . ' WHERE ev.id = ?', [$id]);
        return $r ? self::versApi($r) : null;
    }

    public static function toutes(?array $stagiaireIds = null): array
    {
        if ($stagiaireIds !== null && $stagiaireIds === []) {
            return [];
        }
        $sql = self::SELECT . ($stagiaireIds !== null ? ' WHERE ev.stagiaire_id IN (' . self::marqueurs($stagiaireIds) . ')' : '') . ' ORDER BY ev.created_at DESC, ev.id DESC LIMIT 1000';
        return array_map([self::class, 'versApi'], self::tous($sql, $stagiaireIds ?? []));
    }
}
