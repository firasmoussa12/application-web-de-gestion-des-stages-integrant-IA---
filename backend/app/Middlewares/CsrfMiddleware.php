<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Protection CSRF : toute requête d'écriture d'un utilisateur connecté
 * doit porter l'en-tête X-CSRF-Token égal au jeton de sa session
 * (en plus du cookie SameSite et du contrôle de l'origine).
 */
final class CsrfMiddleware implements Middleware
{
    public function handle(Request $requete, callable $suivant, string ...$arguments): Response
    {
        if ($requete->estEcriture()) {
            $attendu = Session::csrf();
            $recu = $requete->entete('X-CSRF-Token') ?? '';
            if (!is_string($attendu) || $attendu === '' || !hash_equals($attendu, $recu)) {
                throw HttpException::forbidden('Jeton de sécurité invalide. Rechargez la page et réessayez.');
            }
        }
        return $suivant($requete);
    }
}
