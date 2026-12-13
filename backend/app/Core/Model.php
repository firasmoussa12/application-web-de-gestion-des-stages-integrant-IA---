<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Modèle de base : accès à la table via des requêtes préparées.
 * Les noms de tables et de colonnes proviennent uniquement du code
 * (jamais de la requête HTTP).
 */
abstract class Model
{
    protected static string $table;

    protected static function db(): PDO
    {
        return Database::connexion();
    }

    protected static function un(string $sql, array $params = []): ?array
    {
        $stmt = static::db()->prepare($sql);
        $stmt->execute($params);
        $ligne = $stmt->fetch();
        return $ligne === false ? null : $ligne;
    }

    protected static function tous(string $sql, array $params = []): array
    {
        $stmt = static::db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    protected static function valeur(string $sql, array $params = []): mixed
    {
        $stmt = static::db()->prepare($sql);
        $stmt->execute($params);
        $v = $stmt->fetchColumn();
        return $v === false ? null : $v;
    }

    protected static function executer(string $sql, array $params = []): int
    {
        $stmt = static::db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function trouver(int $id): ?array
    {
        return static::un('SELECT * FROM ' . static::$table . ' WHERE id = ?', [$id]);
    }

    public static function existe(int $id): bool
    {
        return static::valeur('SELECT 1 FROM ' . static::$table . ' WHERE id = ?', [$id]) !== null;
    }

    /** INSERT à partir d'un tableau colonne => valeur ; renvoie l'id créé. */
    public static function inserer(array $donnees): int
    {
        $colonnes = array_keys($donnees);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            static::$table,
            implode(', ', $colonnes),
            implode(', ', array_fill(0, count($colonnes), '?'))
        );
        static::executer($sql, array_values($donnees));
        return (int)static::db()->lastInsertId();
    }

    public static function modifier(int $id, array $donnees): int
    {
        if ($donnees === []) {
            return 0;
        }
        $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($donnees)));
        return static::executer('UPDATE ' . static::$table . " SET $set WHERE id = ?", [...array_values($donnees), $id]);
    }

    public static function supprimer(int $id): int
    {
        return static::executer('DELETE FROM ' . static::$table . ' WHERE id = ?', [$id]);
    }

    /** Placeholders « ?, ?, ? » pour une clause IN. */
    protected static function marqueurs(array $valeurs): string
    {
        return implode(', ', array_fill(0, max(1, count($valeurs)), '?'));
    }
}
