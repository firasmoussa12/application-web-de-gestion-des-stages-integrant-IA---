<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\Request;
use App\Core\Response;
use App\Services\AccessControl;

/**
 * Vérifie les droits sur la ressource « stagiaire » désignée par {id}
 * (anti-IDOR) : admin = tous, encadreur = stagiaires affectés (affectation
 * active), stagiaire = lui-même uniquement.
 */
final class StagiaireAccessMiddleware implements Middleware
{
    public function handle(Request $requete, callable $suivant, string ...$arguments): Response
    {
        $param = $arguments[0] ?? 'id';
        (new AccessControl())->exigerAccesStagiaire($requete->utilisateur(), $requete->paramId($param));
        return $suivant($requete);
    }
}
