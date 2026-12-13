<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/** Limitation de débit persistante (table rate_limits). */
final class RateLimiter
{
    public static function cle(string ...$parties): string
    {
        return hash('sha256', strtolower(implode('|', $parties)));
    }

    public function compter(string $bucket, string $cle, int $fenetre): int
    {
        $stmt = Database::connexion()->prepare(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND cle = ? AND created_at > (NOW() - INTERVAL ? SECOND)'
        );
        $stmt->execute([$bucket, $cle, $fenetre]);
        return (int)$stmt->fetchColumn();
    }

    public function enregistrer(string $bucket, string $cle): void
    {
        $pdo = Database::connexion();
        $pdo->prepare('INSERT INTO rate_limits (bucket, cle) VALUES (?, ?)')->execute([$bucket, $cle]);
        if (random_int(1, 50) === 1) { // nettoyage occasionnel
            $pdo->exec('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)');
        }
    }

    public function effacer(string $bucket, string $cle): void
    {
        Database::connexion()->prepare('DELETE FROM rate_limits WHERE bucket = ? AND cle = ?')->execute([$bucket, $cle]);
    }

    public function depasse(string $bucket, string $cle, int $max, int $fenetre): bool
    {
        return $this->compter($bucket, $cle, $fenetre) >= $max;
    }

    /** 429 si la limite est atteinte, sinon l'événement est enregistré. */
    public function limiterOuRefuser(string $bucket, string $cle, int $max, int $fenetre, string $message): void
    {
        if ($this->depasse($bucket, $cle, $max, $fenetre)) {
            throw HttpException::tooMany($message, $fenetre);
        }
        $this->enregistrer($bucket, $cle);
    }
}
