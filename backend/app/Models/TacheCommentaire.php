<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class TacheCommentaire extends Model
{
    protected static string $table = 'tache_commentaires';

    public static function deTache(int $tacheId): array
    {
        $lignes = self::tous('SELECT * FROM tache_commentaires WHERE tache_id = ? ORDER BY id', [$tacheId]);
        return array_map(fn($r) => [
            'id' => (int)$r['id'],
            'tacheId' => (int)$r['tache_id'],
            'auteurRole' => $r['auteur_role'],
            'auteurId' => (int)$r['auteur_id'],
            'auteurNom' => Utilisateur::nom($r['auteur_role'], (int)$r['auteur_id']),
            'type' => $r['type'],
            'contenu' => $r['contenu'],
            'creeLe' => $r['created_at'],
        ], $lignes);
    }

    public static function ajouter(int $tacheId, array $u, string $type, string $contenu): int
    {
        return self::inserer([
            'tache_id' => $tacheId,
            'auteur_role' => $u['role'],
            'auteur_id' => $u['id'],
            'type' => $type,
            'contenu' => $contenu,
        ]);
    }

    /** Derniers commentaires des encadreurs pour un stagiaire (espace stagiaire). */
    public static function derniersPourStagiaire(int $stagiaireId, int $limite = 8): array
    {
        $lignes = self::tous(
            "SELECT c.*, t.titre AS tache_titre FROM tache_commentaires c JOIN taches t ON t.id = c.tache_id
             WHERE t.stagiaire_id = ? AND c.auteur_role = 'encadreur' ORDER BY c.id DESC LIMIT " . (int)$limite,
            [$stagiaireId]
        );
        return array_map(fn($r) => [
            'id' => (int)$r['id'],
            'tacheId' => (int)$r['tache_id'],
            'tacheTitre' => $r['tache_titre'],
            'auteurNom' => Utilisateur::nom('encadreur', (int)$r['auteur_id']),
            'type' => $r['type'],
            'contenu' => $r['contenu'],
            'creeLe' => $r['created_at'],
        ], $lignes);
    }
}
