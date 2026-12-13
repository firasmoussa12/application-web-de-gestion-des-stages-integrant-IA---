<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Chargeur minimal de fichier .env (CLE=valeur).
 * Les variables déjà présentes dans l'environnement du serveur
 * (Apache SetEnv, variables système) restent prioritaires.
 */
final class Env
{
    private static array $valeurs = [];

    public static function charger(string $fichier): void
    {
        if (!is_file($fichier) || !is_readable($fichier)) {
            return;
        }
        foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ($ligne === '' || $ligne[0] === '#' || !str_contains($ligne, '=')) {
                continue;
            }
            [$cle, $valeur] = array_map('trim', explode('=', $ligne, 2));
            if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $cle)) {
                continue;
            }
            // Guillemets facultatifs autour de la valeur
            if (strlen($valeur) >= 2 && ($valeur[0] === '"' || $valeur[0] === "'") && $valeur[-1] === $valeur[0]) {
                $valeur = substr($valeur, 1, -1);
            } else {
                $valeur = preg_replace('/\s+#.*$/', '', $valeur) ?? $valeur; // commentaire en fin de ligne
            }
            self::$valeurs[$cle] = $valeur;
        }
    }

    public static function get(string $cle, mixed $defaut = null): mixed
    {
        $systeme = getenv($cle);
        if ($systeme !== false && $systeme !== '') {
            return $systeme;
        }
        if (array_key_exists($cle, self::$valeurs) && self::$valeurs[$cle] !== '') {
            return self::$valeurs[$cle];
        }
        return $defaut;
    }

    public static function bool(string $cle, bool $defaut = false): bool
    {
        $v = self::get($cle);
        return $v === null ? $defaut : filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(string $cle, int $defaut): int
    {
        $v = self::get($cle);
        return is_numeric($v) ? (int)$v : $defaut;
    }
}
