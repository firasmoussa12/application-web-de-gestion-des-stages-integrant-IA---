<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Affectation encadreur <-> stagiaire (date_fin NULL = active). */
final class Affectation extends Model
{
    protected static string $table = 'affectations';

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'stagiaireId' => (int)$r['stagiaire_id'],
            'encadreurId' => (int)$r['encadreur_id'],
            'stagiaireNom' => isset($r['s_prenom']) ? trim($r['s_prenom'] . ' ' . $r['s_nom']) : null,
            'encadreurNom' => isset($r['e_prenom']) ? trim($r['e_prenom'] . ' ' . $r['e_nom']) : null,
            'dateDebut' => $r['date_debut'],
            'dateFin' => $r['date_fin'],
            'motifFin' => $r['motif_fin'],
            'active' => $r['date_fin'] === null,
        ];
    }

    public static function estActive(int $encadreurId, int $stagiaireId): bool
    {
        return self::valeur(
            'SELECT 1 FROM affectations WHERE encadreur_id = ? AND stagiaire_id = ? AND date_fin IS NULL',
            [$encadreurId, $stagiaireId]
        ) !== null;
    }

    /** @return int[] */
    public static function stagiairesActifsIds(int $encadreurId): array
    {
        return array_map('intval', array_column(self::tous(
            'SELECT stagiaire_id FROM affectations WHERE encadreur_id = ? AND date_fin IS NULL',
            [$encadreurId]
        ), 'stagiaire_id'));
    }

    /** @return int[] */
    public static function encadreursActifsIds(int $stagiaireId): array
    {
        return array_map('intval', array_column(self::tous(
            'SELECT encadreur_id FROM affectations WHERE stagiaire_id = ? AND date_fin IS NULL',
            [$stagiaireId]
        ), 'encadreur_id'));
    }

    /** Toutes les affectations actives : [stagiaireId => [encadreurId…]]. */
    public static function carteActive(): array
    {
        $carte = [];
        foreach (self::tous('SELECT stagiaire_id, encadreur_id FROM affectations WHERE date_fin IS NULL') as $r) {
            $carte[(int)$r['stagiaire_id']][] = (int)$r['encadreur_id'];
        }
        return $carte;
    }

    public static function historique(?int $stagiaireId = null, ?int $encadreurId = null): array
    {
        $where = [];
        $params = [];
        if ($stagiaireId !== null) {
            $where[] = 'a.stagiaire_id = ?';
            $params[] = $stagiaireId;
        }
        if ($encadreurId !== null) {
            $where[] = 'a.encadreur_id = ?';
            $params[] = $encadreurId;
        }
        $sql = 'SELECT a.*, s.prenom AS s_prenom, s.nom AS s_nom, e.prenom AS e_prenom, e.nom AS e_nom
                FROM affectations a
                JOIN stagiaires s ON s.id = a.stagiaire_id
                JOIN encadreurs e ON e.id = a.encadreur_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY a.date_fin IS NULL DESC, a.id DESC LIMIT 500';
        return array_map([self::class, 'versApi'], self::tous($sql, $params));
    }

    public static function active(int $encadreurId, int $stagiaireId): ?array
    {
        return self::un('SELECT * FROM affectations WHERE encadreur_id = ? AND stagiaire_id = ? AND date_fin IS NULL', [$encadreurId, $stagiaireId]);
    }

    public static function creer(int $encadreurId, int $stagiaireId, ?int $adminId): int
    {
        return self::inserer([
            'encadreur_id' => $encadreurId,
            'stagiaire_id' => $stagiaireId,
            'date_debut' => date('Y-m-d'),
            'affecte_par' => $adminId,
        ]);
    }

    public static function terminer(int $id, string $motif): void
    {
        self::executer('UPDATE affectations SET date_fin = CURDATE(), motif_fin = ? WHERE id = ? AND date_fin IS NULL', [$motif, $id]);
    }

    public static function terminerToutesEncadreur(int $encadreurId, string $motif): void
    {
        self::executer('UPDATE affectations SET date_fin = CURDATE(), motif_fin = ? WHERE encadreur_id = ? AND date_fin IS NULL', [$motif, $encadreurId]);
    }

    public static function nbActives(int $encadreurId): int
    {
        return (int)self::valeur('SELECT COUNT(*) FROM affectations WHERE encadreur_id = ? AND date_fin IS NULL', [$encadreurId]);
    }
}
