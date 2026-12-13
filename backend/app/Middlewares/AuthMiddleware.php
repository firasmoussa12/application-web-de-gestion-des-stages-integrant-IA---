<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Admin;
use App\Models\Encadreur;
use App\Models\Stagiaire;

/**
 * Exige une session valide et un compte toujours actif :
 * un stagiaire refusé, un encadreur désactivé ou un compte supprimé
 * perd l'accès immédiatement (même avec une session ouverte).
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $requete, callable $suivant, string ...$arguments): Response
    {
        $u = Session::utilisateur();
        if ($u === null) {
            throw HttpException::unauthorized(Session::expiree() ? 'Votre session a expiré. Merci de vous reconnecter.' : 'Authentification requise.');
        }

        $actif = match ($u['role']) {
            'admin' => Admin::existe((int)$u['id']),
            'stagiaire' => Stagiaire::estActif((int)$u['id']),
            'encadreur' => Encadreur::estActif((int)$u['id']),
            default => false,
        };
        if (!$actif) {
            Session::detruire();
            throw HttpException::unauthorized("Votre accès n'est plus actif. Merci de contacter l'administrateur.");
        }

        if ($u['role'] === 'stagiaire') {
            Stagiaire::marquerActivite((int)$u['id']);
        }

        $requete->definir('utilisateur', [
            'role' => (string)$u['role'],
            'id' => (int)$u['id'],
            'nom' => (string)$u['nom'],
        ]);
        return $suivant($requete);
    }
}
