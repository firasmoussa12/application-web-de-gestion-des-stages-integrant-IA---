<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * Journalisation des actions importantes (table historique_activites).
 * Sert à la fois de journal d'audit (administrateur) et de fil
 * d'activité d'un stagiaire (stagiaire_id renseigné).
 */
final class Journal
{
    public static string $ip = '';

    public static function enregistrer(
        ?array $acteur,
        string $action,
        string $description,
        ?string $cibleType = null,
        ?int $cibleId = null,
        ?int $stagiaireId = null,
        bool $sensible = false
    ): void {
        try {
            Database::connexion()->prepare(
                'INSERT INTO historique_activites (acteur_role, acteur_id, acteur_nom, action, description, cible_type, cible_id, stagiaire_id, sensible, ip)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $acteur['role'] ?? 'systeme',
                $acteur['id'] ?? null,
                isset($acteur['nom']) ? mb_substr((string)$acteur['nom'], 0, 200) : null,
                mb_substr($action, 0, 60),
                mb_substr($description, 0, 500),
                $cibleType,
                $cibleId,
                $stagiaireId,
                $sensible ? 1 : 0,
                self::$ip !== '' ? mb_substr(self::$ip, 0, 45) : null,
            ]);
        } catch (\Throwable $e) {
            // Le journal ne doit jamais bloquer l'action métier
            Logger::erreur('Journal indisponible : ' . $e->getMessage());
        }
        if ($sensible) {
            Logger::securite(sprintf('%s #%s : %s — %s', $acteur['role'] ?? 'systeme', $acteur['id'] ?? '-', $action, $description));
        }
    }
}
