import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { firstValueFrom, map } from 'rxjs';
import { API_URL } from './api.config';

/** Réponse standard de l'API : { succes, data, message } ou { succes: false, erreur, details }. */
export interface ReponseApi<T> {
  succes: boolean;
  data: T;
  message?: string;
  erreur?: string;
  details?: Record<string, string>;
}

/** Accès typé à l'API REST : déballe « data » et centralise les messages d'erreur. */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private http = inject(HttpClient);

  get<T>(chemin: string, params?: Record<string, string | number | boolean | null | undefined>): Promise<T> {
    let p = new HttpParams();
    for (const [k, v] of Object.entries(params ?? {})) {
      if (v !== null && v !== undefined && v !== '') p = p.set(k, String(v));
    }
    return firstValueFrom(this.http.get<ReponseApi<T>>(API_URL + chemin, { params: p }).pipe(map((r) => r.data)));
  }

  post<T>(chemin: string, corps: unknown = {}): Promise<T> {
    return firstValueFrom(this.http.post<ReponseApi<T>>(API_URL + chemin, corps).pipe(map((r) => r.data)));
  }

  /** Variante renvoyant aussi le message du serveur. */
  postAvecMessage<T>(chemin: string, corps: unknown = {}): Promise<ReponseApi<T>> {
    return firstValueFrom(this.http.post<ReponseApi<T>>(API_URL + chemin, corps));
  }

  put<T>(chemin: string, corps: unknown = {}): Promise<T> {
    return firstValueFrom(this.http.put<ReponseApi<T>>(API_URL + chemin, corps).pipe(map((r) => r.data)));
  }

  patch<T>(chemin: string, corps: unknown = {}): Promise<T> {
    return firstValueFrom(this.http.patch<ReponseApi<T>>(API_URL + chemin, corps).pipe(map((r) => r.data)));
  }

  delete<T>(chemin: string, corps?: unknown): Promise<T> {
    return firstValueFrom(this.http.delete<ReponseApi<T>>(API_URL + chemin, corps ? { body: corps } : {}).pipe(map((r) => r.data)));
  }

  /** URL absolue (téléchargements de fichiers protégés par la session). */
  url(chemin: string): string {
    return API_URL + chemin;
  }

  /** Message lisible à partir d'une erreur de l'API ({ erreur }). */
  static message(error: unknown, parDefaut = 'Une erreur est survenue. Merci de réessayer.'): string {
    if (error instanceof HttpErrorResponse) {
      if (error.status === 0) {
        return `Impossible de contacter le serveur (${API_URL}). Vérifiez qu'Apache est démarré et que cette URL est correcte.`;
      }
      const corps = error.error as { erreur?: string } | null;
      if (corps?.erreur) return corps.erreur;
      return `${parDefaut} (erreur HTTP ${error.status})`;
    }
    return parDefaut;
  }

  /** Erreurs de validation par champ (422). */
  static details(error: unknown): Record<string, string> {
    if (error instanceof HttpErrorResponse) {
      return ((error.error as { details?: Record<string, string> } | null)?.details) ?? {};
    }
    return {};
  }
}
