<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Calcul automatique de l'avancement d'un stage :
 *   progression = 100 × tâches validées (statut « terminée ») / tâches créées.
 * Sans tâche, l'avancement est 0 % et « aucuneTache » vaut true (l'interface
 * l'indique au lieu d'afficher un pourcentage trompeur).
 */
final class ProgressionService
{
    /** @param int[] $stagiaireIds @return array<int, array{pourcentage:int, total:int, terminees:int, enRetard:int, aucuneTache:bool}> */
    public function pour(array $stagiaireIds): array
    {
        $res = [];
        foreach ($stagiaireIds as $id) {
            $res[(int)$id] = self::calculer(0, 0, 0);
        }
        if ($stagiaireIds === []) {
            return $res;
        }
        $in = implode(',', array_fill(0, count($stagiaireIds), '?'));
        $stmt = Database::connexion()->prepare(
            "SELECT stagiaire_id, COUNT(*) AS total, SUM(statut = 'terminee') AS terminees,
                    SUM(date_limite IS NOT NULL AND date_limite < CURDATE() AND statut <> 'terminee') AS retard
             FROM taches WHERE stagiaire_id IN ($in) GROUP BY stagiaire_id"
        );
        $stmt->execute(array_values($stagiaireIds));
        foreach ($stmt->fetchAll() as $r) {
            $res[(int)$r['stagiaire_id']] = self::calculer((int)$r['total'], (int)$r['terminees'], (int)$r['retard']);
        }
        return $res;
    }

    public function unique(int $stagiaireId): array
    {
        return $this->pour([$stagiaireId])[$stagiaireId];
    }

    public static function calculer(int $total, int $terminees, int $enRetard): array
    {
        return [
            'pourcentage' => $total > 0 ? (int)round(100 * $terminees / $total) : 0,
            'total' => $total,
            'terminees' => $terminees,
            'enRetard' => $enRetard,
            'aucuneTache' => $total === 0,
        ];
    }

    /** Moyenne des pourcentages (stagiaires ayant au moins une tâche). */
    public static function moyenne(array $progressions): ?int
    {
        $avec = array_filter($progressions, fn($p) => !$p['aucuneTache']);
        if ($avec === []) {
            return null;
        }
        return (int)round(array_sum(array_column($avec, 'pourcentage')) / count($avec));
    }

    /** Avancement par étape d'un sujet (tâches rattachées à chaque étape). */
    public function parEtape(int $stagiaireId): array
    {
        $stmt = Database::connexion()->prepare(
            "SELECT etape_id, COUNT(*) AS total, SUM(statut = 'terminee') AS terminees
             FROM taches WHERE stagiaire_id = ? AND etape_id IS NOT NULL GROUP BY etape_id"
        );
        $stmt->execute([$stagiaireId]);
        $res = [];
        foreach ($stmt->fetchAll() as $r) {
            $res[(int)$r['etape_id']] = self::calculer((int)$r['total'], (int)$r['terminees'], 0);
        }
        return $res;
    }
}
