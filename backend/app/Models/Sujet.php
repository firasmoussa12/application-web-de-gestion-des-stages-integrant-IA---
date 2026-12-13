<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Sujet extends Model
{
    protected static string $table = 'sujets';

    private const COLONNES = 'sj.*, f.nom AS filiere_nom, e.prenom AS p_prenom, e.nom AS p_nom';
    private const JOINTURES = ' FROM sujets sj LEFT JOIN filieres f ON f.id = sj.filiere_id LEFT JOIN encadreurs e ON e.id = sj.propose_par';

    public static function versApi(array $r, array $etapes = []): array
    {
        return [
            'id' => (int)$r['id'],
            'titre' => $r['titre'],
            'description' => $r['description'],
            'objectifs' => $r['objectifs'] ?? null,
            'competencesRequises' => self::listeCompetences($r['competences_requises'] ?? null),
            'recommandations' => $r['recommandations'] ?? null,
            'filiereId' => $r['filiere_id'] !== null ? (int)$r['filiere_id'] : null,
            'filiereNom' => $r['filiere_nom'] ?? null,
            'stagiaireId' => $r['stagiaire_id'] !== null ? (int)$r['stagiaire_id'] : null,
            'statutValidation' => $r['statut_validation'] ?? 'approuve',
            'proposePar' => isset($r['propose_par']) && $r['propose_par'] !== null ? (int)$r['propose_par'] : null,
            'proposeParNom' => isset($r['p_prenom']) ? trim($r['p_prenom'] . ' ' . $r['p_nom']) : null,
            'motifRefus' => $r['motif_refus'] ?? null,
            'etapes' => $etapes,
            'creeLe' => $r['created_at'] ?? null,
        ];
    }

    /** Compétences stockées une par ligne (ou séparées par des virgules). */
    public static function listeCompetences(?string $texte): array
    {
        if ($texte === null || trim($texte) === '') {
            return [];
        }
        $items = preg_split('/[\r\n,;]+/', $texte) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $items), fn($c) => $c !== '')));
    }

    public static function detail(int $id): ?array
    {
        return self::un('SELECT ' . self::COLONNES . self::JOINTURES . ' WHERE sj.id = ?', [$id]);
    }

    public static function tousPourAdmin(): array
    {
        return self::tous('SELECT ' . self::COLONNES . self::JOINTURES . ' ORDER BY sj.id');
    }

    /** Sujets visibles par un stagiaire : les siens + les sujets approuvés disponibles. */
    public static function pourStagiaire(int $stagiaireId): array
    {
        return self::tous(
            'SELECT ' . self::COLONNES . self::JOINTURES . "
             WHERE sj.stagiaire_id = ? OR (sj.stagiaire_id IS NULL AND sj.statut_validation = 'approuve')
             ORDER BY sj.id",
            [$stagiaireId]
        );
    }

    /** Sujets d'un encadreur : ceux de ses stagiaires + ses propositions. */
    public static function pourEncadreur(int $encadreurId, array $stagiaireIds): array
    {
        $params = [$encadreurId];
        $clause = 'sj.propose_par = ?';
        if ($stagiaireIds !== []) {
            $clause .= ' OR sj.stagiaire_id IN (' . self::marqueurs($stagiaireIds) . ')';
            $params = array_merge($params, $stagiaireIds);
        }
        return self::tous('SELECT ' . self::COLONNES . self::JOINTURES . " WHERE $clause ORDER BY sj.id DESC", $params);
    }

    public static function deStagiaire(int $stagiaireId): array
    {
        return self::tous('SELECT ' . self::COLONNES . self::JOINTURES . ' WHERE sj.stagiaire_id = ? ORDER BY sj.id', [$stagiaireId]);
    }

    /** Candidats pour la recommandation CNN : sujets approuvés et libres de la filière. */
    public static function candidatsRecommandation(int $filiereId, int $limite): array
    {
        return self::tous(
            "SELECT sj.id, sj.titre, sj.description, sj.competences_requises, f.nom AS filiere
             FROM sujets sj LEFT JOIN filieres f ON f.id = sj.filiere_id
             WHERE sj.stagiaire_id IS NULL AND sj.statut_validation = 'approuve'
               AND (sj.filiere_id IS NULL OR sj.filiere_id = ?)
             ORDER BY sj.id DESC LIMIT " . (int)$limite,
            [$filiereId]
        );
    }

    public static function nbProposes(): int
    {
        return (int)self::valeur("SELECT COUNT(*) FROM sujets WHERE statut_validation = 'propose'");
    }
}
