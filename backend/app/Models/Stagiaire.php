<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Stagiaire extends Model
{
    protected static string $table = 'stagiaires';

    private const COLONNES = 's.id, s.nom, s.prenom, s.filiere_id, s.email, s.telephone, s.statut, s.cv, s.projet_zip, s.rapport,
        s.date_debut_stage, s.date_fin_stage, s.statut_stage, s.derniere_activite, s.created_at,
        f.nom AS filiere_nom, f.niveau AS filiere_niveau';

    /** Format API (le mot de passe n'est JAMAIS renvoyé). */
    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'nom' => $r['nom'],
            'prenom' => $r['prenom'],
            'filiereId' => (int)$r['filiere_id'],
            'filiereNom' => $r['filiere_nom'] ?? null,
            'niveau' => $r['filiere_niveau'] ?? null,
            'email' => $r['email'],
            'telephone' => $r['telephone'] ?? null,
            'statut' => $r['statut'],
            // Indique seulement si un fichier existe ; le téléchargement passe par l'API contrôlée
            'cv' => $r['cv'] ?? null,
            'projetZip' => $r['projet_zip'] ?? null,
            'rapport' => $r['rapport'] ?? null,
            'dateDebutStage' => $r['date_debut_stage'] ?? null,
            'dateFinStage' => $r['date_fin_stage'] ?? null,
            'statutStage' => $r['statut_stage'] ?? 'non_demarre',
            'derniereActivite' => $r['derniere_activite'] ?? null,
            'creeLe' => $r['created_at'] ?? null,
        ];
    }

    public static function liste(): array
    {
        return self::tous('SELECT ' . self::COLONNES . ' FROM stagiaires s JOIN filieres f ON f.id = s.filiere_id ORDER BY s.id');
    }

    public static function detail(int $id): ?array
    {
        return self::un('SELECT ' . self::COLONNES . ' FROM stagiaires s JOIN filieres f ON f.id = s.filiere_id WHERE s.id = ?', [$id]);
    }

    /** @param int[] $ids */
    public static function parIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        return self::tous('SELECT ' . self::COLONNES . ' FROM stagiaires s JOIN filieres f ON f.id = s.filiere_id WHERE s.id IN (' . self::marqueurs($ids) . ') ORDER BY s.prenom, s.nom', array_values($ids));
    }

    public static function parEmail(string $email): ?array
    {
        return self::un('SELECT id, nom, prenom, password, statut FROM stagiaires WHERE email = ? LIMIT 1', [$email]);
    }

    public static function emailPris(string $email, int $ignorerId = 0): bool
    {
        return self::valeur('SELECT id FROM stagiaires WHERE email = ? AND id <> ?', [$email, $ignorerId]) !== null;
    }

    public static function estActif(int $id): bool
    {
        return self::valeur('SELECT statut FROM stagiaires WHERE id = ?', [$id]) === 'accepte';
    }

    public static function marquerActivite(int $id): void
    {
        self::executer(
            'UPDATE stagiaires SET derniere_activite = NOW() WHERE id = ? AND (derniere_activite IS NULL OR derniere_activite < NOW() - INTERVAL 2 MINUTE)',
            [$id]
        );
    }

    public static function hashMotDePasse(int $id): ?string
    {
        $v = self::valeur('SELECT password FROM stagiaires WHERE id = ?', [$id]);
        return is_string($v) ? $v : null;
    }

    public static function changerMotDePasse(int $id, string $hash): void
    {
        self::executer('UPDATE stagiaires SET password = ? WHERE id = ?', [$hash, $id]);
    }

    public static function nomComplet(int $id): string
    {
        $r = self::un('SELECT prenom, nom FROM stagiaires WHERE id = ?', [$id]);
        return $r ? trim($r['prenom'] . ' ' . $r['nom']) : 'Stagiaire #' . $id;
    }

    /** Un stagiaire qui n'est plus accepté libère ses sujets et ses affectations actives. */
    public static function libererAffectations(int $id, string $motif): void
    {
        self::executer('UPDATE sujets SET stagiaire_id = NULL WHERE stagiaire_id = ?', [$id]);
        self::executer('UPDATE affectations SET date_fin = CURDATE(), motif_fin = ? WHERE stagiaire_id = ? AND date_fin IS NULL', [$motif, $id]);
    }
}
