<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\Request;
use App\Core\Response;
use App\Services\RateLimiter;

/**
 * Limitation des requêtes : 'limite:bucket,max,fenetreSecondes'.
 * Clé = utilisateur connecté, sinon adresse IP.
 */
final class RateLimitMiddleware implements Middleware
{
    public function handle(Request $requete, callable $suivant, string ...$arguments): Response
    {
        [$bucket, $max, $fenetre] = array_pad($arguments, 3, null);
        $u = $requete->attribut('utilisateur');
        $cle = is_array($u) ? RateLimiter::cle('u', $u['role'], (string)$u['id']) : RateLimiter::cle('ip', $requete->ip());
        (new RateLimiter())->limiterOuRefuser(
            (string)$bucket,
            $cle,
            (int)($max ?? 60),
            (int)($fenetre ?? 60),
            'Trop de requêtes. Merci de patienter quelques instants.'
        );
        return $suivant($requete);
    }
}
