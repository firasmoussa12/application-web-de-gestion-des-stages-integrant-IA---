import { Injectable, computed, inject, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { ApiService } from './api.service';

export type Role = 'admin' | 'stagiaire' | 'encadreur' | null;
export type LoginResult = 'ok' | 'invalide' | 'en_attente' | 'refuse' | 'desactive' | 'trop_de_tentatives' | 'erreur_serveur' | 'injoignable';

interface EtatSession {
  connecte: boolean;
  role?: 'admin' | 'stagiaire' | 'encadreur';
  id?: number;
  nomAffiche?: string;
  stagiaireId?: number | null;
  encadreurId?: number | null;
  csrfToken?: string | null;
  redirection?: string;
  resultat?: string;
}

/** Espace d'accueil de chaque rôle. */
export const ESPACES: Record<'admin' | 'stagiaire' | 'encadreur', string> = {
  admin: '/tableau-de-bord',
  encadreur: '/encadreur/dashboard',
  stagiaire: '/dashboard',
};

/**
 * Authentification par session PHP (cookie HttpOnly).
 * Le rôle est fourni par le serveur (GET /api/auth/me) ; chaque API vérifie
 * elle-même les droits. Le jeton CSRF reste en mémoire.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private api = inject(ApiService);

  isLoggedIn = signal<boolean>(false);
  derniereErreur = signal<string>('');
  currentUser = signal<string | null>(null);
  role = signal<Role>(null);
  utilisateurId = signal<number | null>(null);
  currentStagiaireId = signal<number | null>(null);
  currentEncadreurId = signal<number | null>(null);
  csrfToken = signal<string | null>(null);

  espace = computed(() => {
    const r = this.role();
    return r ? ESPACES[r] : '/login';
  });

  libelleRole = computed(() => ({ admin: 'Administrateur', encadreur: 'Encadreur', stagiaire: 'Stagiaire' } as const)[this.role() ?? 'stagiaire']);

  /** Appelé au démarrage de l'application (APP_INITIALIZER). */
  async restaurerSession(): Promise<void> {
    try {
      const s = await this.api.get<EtatSession>('/auth/me');
      if (s.connecte && s.role) {
        this.appliquer(s);
      } else {
        this.terminerSessionLocale();
      }
    } catch {
      this.terminerSessionLocale();
    }
  }

  async login(username: string, password: string): Promise<LoginResult> {
    try {
      const r = await this.api.post<EtatSession>('/auth/login', { username: username.trim(), password });
      if (r.resultat !== 'ok' || !r.role) {
        return (r.resultat as LoginResult) ?? 'erreur_serveur';
      }
      this.appliquer(r);
      return 'ok';
    } catch (error) {
      this.derniereErreur.set(ApiService.message(error));
      if (error instanceof HttpErrorResponse && error.status === 429) return 'trop_de_tentatives';
      if (error instanceof HttpErrorResponse && error.status === 0) return 'injoignable';
      return 'erreur_serveur';
    }
  }

  private appliquer(s: EtatSession): void {
    this.isLoggedIn.set(true);
    this.currentUser.set(s.nomAffiche ?? '');
    this.role.set(s.role ?? null);
    this.utilisateurId.set(s.id ?? null);
    this.currentStagiaireId.set(s.stagiaireId ?? null);
    this.currentEncadreurId.set(s.encadreurId ?? null);
    this.csrfToken.set(s.csrfToken ?? null);
  }

  /** Efface l'état local (sans appel serveur). */
  terminerSessionLocale(): void {
    this.isLoggedIn.set(false);
    this.currentUser.set(null);
    this.role.set(null);
    this.utilisateurId.set(null);
    this.currentStagiaireId.set(null);
    this.currentEncadreurId.set(null);
    this.csrfToken.set(null);
  }

  async logout(): Promise<void> {
    try {
      await this.api.post('/auth/logout');
    } catch {
      /* la session locale est effacée dans tous les cas */
    }
    this.terminerSessionLocale();
  }

  renommer(nom: string): void {
    this.currentUser.set(nom);
  }

  // ---------------------------------------------------------------- Récupération du mot de passe
  async listeQuestionsSecurite(): Promise<string[]> {
    return (await this.api.get<{ questions: string[] }>('/auth/questions')).questions;
  }

  async questionRecuperation(email: string): Promise<string> {
    return (await this.api.post<{ question: string }>('/auth/recuperation/question', { email: email.trim() })).question;
  }

  async verifierReponseSecurite(email: string, reponse: string): Promise<string> {
    return (await this.api.post<{ token: string }>('/auth/recuperation/verifier', { email: email.trim(), reponse })).token;
  }

  async reinitialiserMotDePasse(token: string, password: string, passwordConfirmation: string): Promise<string> {
    const r = await this.api.postAvecMessage('/auth/reinitialisation', { token, password, passwordConfirmation });
    return r.message ?? 'Mot de passe réinitialisé.';
  }

  // ---------------------------------------------------------------- Activation (encadreur)
  infosActivation(token: string): Promise<{ prenom: string; nom: string; email: string; questions: string[] }> {
    return this.api.get(`/auth/activation/${encodeURIComponent(token)}`);
  }

  async activerCompte(donnees: { token: string; password: string; passwordConfirmation: string; question: string; reponse: string }): Promise<string> {
    const r = await this.api.postAvecMessage('/auth/activation', donnees);
    return r.message ?? 'Compte activé.';
  }

  // ---------------------------------------------------------------- Mon compte
  etatCompte(): Promise<{ role: string; profil: any; questionDefinie: boolean; question: string | null; questions: string[] }> {
    return this.api.get('/compte');
  }

  async changerMotDePasse(actuel: string, nouveau: string, confirmation: string): Promise<string> {
    await this.api.put('/compte/mot-de-passe', { actuel, nouveau, confirmation });
    return 'Votre mot de passe a été modifié.';
  }

  async changerQuestion(motDePasse: string, question: string, reponse: string): Promise<string> {
    await this.api.put('/compte/question', { motDePasse, question, reponse });
    return 'Votre question de sécurité a été enregistrée.';
  }

  modifierProfil(profil: Record<string, string | null>): Promise<any> {
    return this.api.put('/compte/profil', profil);
  }

  messageErreur(error: unknown, parDefaut = 'Une erreur est survenue. Merci de réessayer.'): string {
    return ApiService.message(error, parDefaut);
  }
}

/** Politique de mot de passe (identique au serveur). Renvoie un message ou null. */
export function erreurMotDePasse(motDePasse: string): string | null {
  if (motDePasse.length < 8) return 'Le mot de passe doit contenir au moins 8 caractères.';
  if (motDePasse.length > 128) return 'Le mot de passe est trop long (128 caractères maximum).';
  if (!/[A-Za-z]/.test(motDePasse) || !/\d/.test(motDePasse)) return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
  return null;
}
