import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { API_BASE_URL } from './api.config';
import { AuthService } from './auth.service';

/**
 * Pour toutes les requêtes vers l'API PHP :
 * - envoie le cookie de session (withCredentials)
 * - ajoute le jeton CSRF sur les requêtes d'écriture
 * - session expirée ou compte désactivé (401) : déconnexion locale et retour à la connexion
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_BASE_URL)) {
    return next(req);
  }
  const auth = inject(AuthService);
  const router = inject(Router);

  let headers = req.headers;
  const csrf = auth.csrfToken();
  if (csrf && !['GET', 'HEAD', 'OPTIONS'].includes(req.method)) {
    headers = headers.set('X-CSRF-Token', csrf);
  }

  return next(req.clone({ withCredentials: true, headers })).pipe(
    catchError((error: unknown) => {
      const publique = /\/api\/auth\//.test(req.url);
      if (error instanceof HttpErrorResponse && error.status === 401 && !publique && auth.isLoggedIn()) {
        auth.terminerSessionLocale();
        router.navigate(['/login'], { queryParams: { expiree: 1 } });
      }
      return throwError(() => error);
    })
  );
};
