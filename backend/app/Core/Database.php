<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/** Connexion PDO unique (requêtes préparées natives, exceptions, UTF-8). */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connexion(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::get('database');
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
            try {
                self::$pdo = new PDO($dsn, (string)$c['user'], (string)$c['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                ]);
            } catch (PDOException $e) {
                Logger::erreur('Connexion MySQL impossible : ' . $e->getMessage());
                throw new HttpException(503, "Connexion à la base de données impossible. Vérifiez que MySQL est démarré et que la base « {$c['name']} » existe.");
            }
        }
        return self::$pdo;
    }

    /** Remplace la connexion (tests). */
    public static function definir(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    /** Exécute $fn dans une transaction (validation ou annulation automatique). */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::connexion();
        if ($pdo->inTransaction()) {
            return $fn($pdo);
        }
        $pdo->beginTransaction();
        try {
            $resultat = $fn($pdo);
            $pdo->commit();
            return $resultat;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
