<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Encadreur extends Model
{
    protected static string $table = 'encadreurs';

    private const COLONNES = 'e.id, e.nom, e.prenom, e.fonction, e.specialite, e.email, e.telephone, e.bureau, e.actif,
        (e.password IS NOT NULL) AS compte_active, e.capacite_max, e.peut_voir_analyses, e.peut_proposer_sujets,
        e.derniere_connexion, e.created_at,
        (SELECT COUNT(*) FROM affectations a WHERE a.encadreur_id = e.id AND a.date_fin IS NULL) AS nb_stagiaires';

    /** Format API. $complet = informations réservées à l'administrateur et à l'encadreur lui-même. */
    public static function versApi(array $r, bool $complet = true): array
    {
        $base = [
            'id' => (int)$r['id'],
            'nom' => $r['nom'],
            'prenom' => $r['prenom'],
            'fonction' => $r['fonction'],
            'specialite' => $r['specialite'] ?? null,
            'email' => $r['email'] ?? '',
            'telephone' => $r['telephone'] ?? '',
            'bureau' => $r['bureau'] ?? null,
        ];
        if (!$complet) {
            return $base;
        }
        return $base + [
            'actif' => (bool)$r['actif'],
            'compteActive' => (bool)$r['compte_active'],
            'etatCompte' => !$r['compte_active'] ? 'en_attente_activation' : ((bool)$r['actif'] ? 'actif' : 'desactive'),
            'capaciteMax' => (int)$r['capacite_max'],
            'nbStagiaires' => (int)($r['nb_stagiaires'] ?? 0),
            'permissions' => [
                'voirAnalyses' => (bool)$r['peut_voir_analyses'],
                'proposerSujets' => (bool)$r['peut_proposer_sujets'],
            ],
            'derniereConnexion' => $r['derniere_connexion'] ?? null,
            'creeLe' => $r['created_at'] ?? null,
            'stagiaireIds' => [],
        ];
    }

    public static function liste(): array
    {
        return self::tous('SELECT ' . self::COLONNES . ' FROM encadreurs e ORDER BY e.nom, e.prenom');
    }

    public static function detail(int $id): ?array
    {
        return self::un('SELECT ' . self::COLONNES . ' FROM encadreurs e WHERE e.id = ?', [$id]);
    }

    public static function parEmail(string $email): ?array
    {
        return self::un('SELECT id, nom, prenom, email, password, actif FROM encadreurs WHERE email = ? LIMIT 1', [$email]);
    }

    public static function emailPris(string $email, int $ignorerId = 0): bool
    {
        return self::valeur('SELECT id FROM encadreurs WHERE email = ? AND id <> ?', [$email, $ignorerId]) !== null;
    }

    /** Compte utilisable : activé (mot de passe défini) et non désactivé par l'administrateur. */
    public static function estActif(int $id): bool
    {
        return self::valeur('SELECT 1 FROM encadreurs WHERE id = ? AND actif = 1 AND password IS NOT NULL', [$id]) !== null;
    }

    public static function hashMotDePasse(int $id): ?string
    {
        $v = self::valeur('SELECT password FROM encadreurs WHERE id = ?', [$id]);
        return is_string($v) ? $v : null;
    }

    public static function changerMotDePasse(int $id, string $hash): void
    {
        self::executer('UPDATE encadreurs SET password = ? WHERE id = ?', [$hash, $id]);
    }

    public static function marquerConnexion(int $id): void
    {
        self::executer('UPDATE encadreurs SET derniere_connexion = NOW() WHERE id = ?', [$id]);
    }

    public static function permission(int $id, string $colonne): bool
    {
        $autorisees = ['peut_voir_analyses', 'peut_proposer_sujets'];
        if (!in_array($colonne, $autorisees, true)) {
            return false;
        }
        return (bool)self::valeur("SELECT $colonne FROM encadreurs WHERE id = ?", [$id]);
    }

    public static function nomComplet(int $id): string
    {
        $r = self::un('SELECT prenom, nom FROM encadreurs WHERE id = ?', [$id]);
        return $r ? trim($r['prenom'] . ' ' . $r['nom']) : 'Encadreur #' . $id;
    }
}
