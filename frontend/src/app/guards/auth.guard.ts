import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../services/auth.service';

// Ces gardes améliorent la navigation ; la sécurité réelle est appliquée
// par l'API PHP (session, rôle et droits sur chaque ressource vérifiés côté serveur).

export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  return auth.isLoggedIn() ? true : inject(Router).createUrlTree(['/login']);
};

/** Fabrique de garde : accès réservé à un rôle, sinon redirection vers l'espace de l'utilisateur. */
function gardeRole(role: 'admin' | 'stagiaire' | 'encadreur'): CanActivateFn {
  return () => {
    const auth = inject(AuthService);
    const router = inject(Router);
    if (!auth.isLoggedIn()) return router.createUrlTree(['/login']);
    return auth.role() === role ? true : router.createUrlTree([auth.espace()]);
  };
}

export const adminGuard = gardeRole('admin');
export const stagiaireGuard = gardeRole('stagiaire');
export const encadreurGuard = gardeRole('encadreur');

/** Pages publiques (connexion, inscription) : un utilisateur connecté va à son espace. */
export const visiteurGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  return auth.isLoggedIn() ? inject(Router).createUrlTree([auth.espace()]) : true;
};
