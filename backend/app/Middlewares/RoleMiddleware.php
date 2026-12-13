<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Contrôle d'accès basé sur les rôles (RBAC) : 'role:admin,encadreur'. */
final class RoleMiddleware implements Middleware
{
    private const LIBELLES = ['admin' => "l'administrateur", 'encadreur' => 'aux encadreurs', 'stagiaire' => 'aux stagiaires'];

    public function handle(Request $requete, callable $suivant, string ...$roles): Response
    {
        $role = $requete->utilisateur()['role'];
        if (!in_array($role, $roles, true)) {
            $cible = implode(' et ', array_map(fn($r) => self::LIBELLES[$r] ?? $r, $roles));
            throw HttpException::forbidden("Accès réservé à $cible.");
        }
        return $suivant($requete);
    }
}
