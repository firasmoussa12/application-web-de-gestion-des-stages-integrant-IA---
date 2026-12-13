<?php

declare(strict_types=1);

namespace App\Core;

/** Accès en lecture à la configuration (config/*.php), notation pointée : config('db.host'). */
final class Config
{
    private static array $items = [];

    public static function charger(string $dossier): void
    {
        foreach (glob(rtrim($dossier, '/') . '/*.php') ?: [] as $fichier) {
            self::$items[basename($fichier, '.php')] = require $fichier;
        }
    }

    public static function get(string $cle, mixed $defaut = null): mixed
    {
        $valeur = self::$items;
        foreach (explode('.', $cle) as $partie) {
            if (!is_array($valeur) || !array_key_exists($partie, $valeur)) {
                return $defaut;
            }
            $valeur = $valeur[$partie];
        }
        return $valeur;
    }

    /** Réservé aux tests. */
    public static function set(string $cle, mixed $valeur): void
    {
        $ref = &self::$items;
        foreach (explode('.', $cle) as $partie) {
            if (!isset($ref[$partie]) || !is_array($ref[$partie])) {
                $ref[$partie] = [];
            }
            $ref = &$ref[$partie];
        }
        $ref = $valeur;
    }
}
