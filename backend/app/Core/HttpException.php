<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Erreur métier destinée au client : code HTTP + message lisible en français.
 * $details : erreurs par champ (validation 422) ou informations complémentaires.
 */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $statut,
        string $message,
        public readonly array $details = [],
        public readonly array $entetes = []
    ) {
        parent::__construct($message, $statut);
    }

    public static function badRequest(string $m, array $d = []): self { return new self(400, $m, $d); }
    public static function unauthorized(string $m = 'Authentification requise.'): self { return new self(401, $m); }
    public static function forbidden(string $m = 'Accès refusé.'): self { return new self(403, $m); }
    public static function notFound(string $m = 'Ressource introuvable.'): self { return new self(404, $m); }
    public static function conflict(string $m): self { return new self(409, $m); }
    public static function unprocessable(string $m, array $d = []): self { return new self(422, $m, $d); }
    public static function tooMany(string $m, int $retryAfter): self { return new self(429, $m, [], ['Retry-After' => (string)$retryAfter]); }
}
