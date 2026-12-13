<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SujetEtape extends Model
{
    protected static string $table = 'sujet_etapes';

    public static function versApi(array $r): array
    {
        return [
            'id' => (int)$r['id'],
            'sujetId' => (int)$r['sujet_id'],
            'ordre' => (int)$r['ordre'],
            'titre' => $r['titre'],
            'description' => $r['description'],
        ];
    }

    public static function deSujet(int $sujetId): array
    {
        return array_map([self::class, 'versApi'], self::tous('SELECT * FROM sujet_etapes WHERE sujet_id = ? ORDER BY ordre, id', [$sujetId]));
    }

    /** @param int[] $sujetIds  @return array<int, array> sujetId => étapes */
    public static function parSujets(array $sujetIds): array
    {
        if ($sujetIds === []) {
            return [];
        }
        $carte = [];
        foreach (self::tous('SELECT * FROM sujet_etapes WHERE sujet_id IN (' . self::marqueurs($sujetIds) . ') ORDER BY ordre, id', array_values($sujetIds)) as $r) {
            $carte[(int)$r['sujet_id']][] = self::versApi($r);
        }
        return $carte;
    }

    /** Remplace les étapes d'un sujet (les ids existants sont conservés pour les tâches liées). */
    public static function synchroniser(int $sujetId, array $etapes): void
    {
        $existants = array_map('intval', array_column(self::tous('SELECT id FROM sujet_etapes WHERE sujet_id = ?', [$sujetId]), 'id'));
        $gardes = [];
        foreach (array_values($etapes) as $i => $e) {
            $id = isset($e['id']) ? (int)$e['id'] : 0;
            if ($id > 0 && in_array($id, $existants, true)) {
                self::modifier($id, ['ordre' => $i + 1, 'titre' => $e['titre'], 'description' => $e['description']]);
                $gardes[] = $id;
            } else {
                $gardes[] = self::inserer(['sujet_id' => $sujetId, 'ordre' => $i + 1, 'titre' => $e['titre'], 'description' => $e['description']]);
            }
        }
        foreach (array_diff($existants, $gardes) as $id) {
            self::supprimer($id);
        }
    }
}
