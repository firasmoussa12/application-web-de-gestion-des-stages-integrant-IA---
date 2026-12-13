import { Injectable, inject } from '@angular/core';
import { ApiService } from './api.service';
import {
  Activite, Commentaire, CompetencesStagiaire, Contact, DashboardAdmin, DashboardEncadreur, DashboardStagiaire,
  Evaluation, FicheStagiaire, Livrable, Message, NotificationApp, Reunion, Tache, ChargeEncadreur,
} from '../models/suivi.model';
import { Progression, Stagiaire } from '../models/stagiaire.model';
import { Sujet, SujetEtape } from '../models/sujet.model';

/** Suivi des stages : tâches, livrables, évaluations, réunions, messagerie, notifications, tableaux de bord. */
@Injectable({ providedIn: 'root' })
export class SuiviService {
  private api = inject(ApiService);

  // ---------------------------------------------------------------- Tableaux de bord
  dashboardEncadreur(): Promise<DashboardEncadreur> { return this.api.get('/encadreur/dashboard'); }
  dashboardStagiaire(): Promise<DashboardStagiaire> { return this.api.get('/stagiaire/dashboard'); }
  dashboardAdmin(): Promise<DashboardAdmin> { return this.api.get('/admin/dashboard'); }

  // ---------------------------------------------------------------- Espace encadreur
  mesStagiaires(): Promise<(Stagiaire & { sujet: { id: number; titre: string } | null; livrablesEnAttente: number; nbEvaluations: number })[]> {
    return this.api.get('/encadreur/stagiaires');
  }
  ficheStagiaire(id: number): Promise<FicheStagiaire> { return this.api.get(`/encadreur/stagiaires/${id}`); }
  sujetsEncadreur(): Promise<Sujet[]> { return this.api.get('/encadreur/sujets'); }
  tachesEncadreur(): Promise<Tache[]> { return this.api.get('/encadreur/taches'); }
  livrablesEncadreur(): Promise<Livrable[]> { return this.api.get('/encadreur/livrables'); }
  evaluationsEncadreur(): Promise<Evaluation[]> { return this.api.get('/encadreur/evaluations'); }
  competences(stagiaireId: number): Promise<CompetencesStagiaire> { return this.api.get(`/stagiaires/${stagiaireId}/competences`); }

  // ---------------------------------------------------------------- Sujets (encadreur)
  enregistrerEtapes(sujetId: number, etapes: SujetEtape[]): Promise<SujetEtape[]> { return this.api.put(`/sujets/${sujetId}/etapes`, { etapes }); }
  enregistrerPedagogie(sujetId: number, p: { objectifs: string | null; competencesRequises: string[]; recommandations: string | null }): Promise<Sujet> {
    return this.api.patch(`/sujets/${sujetId}/pedagogie`, p);
  }
  proposerSujet(s: Partial<Sujet>) { return this.api.postAvecMessage<Sujet>('/sujets', s); }
  modifierSujet(id: number, s: Partial<Sujet>): Promise<Sujet> { return this.api.put(`/sujets/${id}`, s); }
  supprimerSujet(id: number): Promise<void> { return this.api.delete(`/sujets/${id}`); }

  // ---------------------------------------------------------------- Tâches
  taches(stagiaireId: number): Promise<Tache[]> { return this.api.get(`/stagiaires/${stagiaireId}/taches`); }
  tache(id: number): Promise<Tache & { commentaires: Commentaire[] }> { return this.api.get(`/taches/${id}`); }
  creerTache(stagiaireId: number, t: Partial<Tache>): Promise<Tache> { return this.api.post(`/stagiaires/${stagiaireId}/taches`, t); }
  modifierTache(id: number, t: Partial<Tache>): Promise<Tache> { return this.api.patch(`/taches/${id}`, t); }
  supprimerTache(id: number): Promise<void> { return this.api.delete(`/taches/${id}`); }
  soumettreTache(id: number, commentaire: string): Promise<Tache> { return this.api.post(`/taches/${id}/soumission`, { commentaire }); }
  validerTache(id: number, decision: 'valider' | 'corriger', commentaire: string): Promise<Tache & { progression: Progression }> {
    return this.api.post(`/taches/${id}/validation`, { decision, commentaire });
  }
  commentaires(id: number): Promise<Commentaire[]> { return this.api.get(`/taches/${id}/commentaires`); }
  commenter(id: number, contenu: string): Promise<Commentaire[]> { return this.api.post(`/taches/${id}/commentaires`, { contenu }); }
  progression(stagiaireId: number): Promise<{ globale: Progression; parEtape: Record<string, Progression> }> { return this.api.get(`/stagiaires/${stagiaireId}/progression`); }

  // ---------------------------------------------------------------- Livrables
  livrables(stagiaireId: number): Promise<Livrable[]> { return this.api.get(`/stagiaires/${stagiaireId}/livrables`); }
  tousLivrables(): Promise<Livrable[]> { return this.api.get('/livrables'); }
  traiterLivrable(id: number, decision: string, justification: string, observations: string): Promise<Livrable[]> {
    return this.api.patch(`/livrables/${id}/validation`, { decision, justification, observations });
  }
  livrableUrl(id: number, telecharger = false): string { return this.api.url(`/livrables/${id}/fichier${telecharger ? '?telecharger=1' : ''}`); }

  // ---------------------------------------------------------------- Évaluations
  evaluations(stagiaireId: number): Promise<Evaluation[]> { return this.api.get(`/stagiaires/${stagiaireId}/evaluations`); }
  toutesEvaluations(): Promise<Evaluation[]> { return this.api.get('/evaluations'); }
  creerEvaluation(stagiaireId: number, e: unknown): Promise<Evaluation> { return this.api.post(`/stagiaires/${stagiaireId}/evaluations`, e); }
  modifierEvaluation(id: number, e: unknown): Promise<Evaluation> { return this.api.put(`/evaluations/${id}`, e); }
  publierEvaluation(id: number, publiee: boolean): Promise<Evaluation> { return this.api.patch(`/evaluations/${id}/publication`, { publiee }); }
  supprimerEvaluation(id: number): Promise<void> { return this.api.delete(`/evaluations/${id}`); }
  evaluationPdfUrl(id: number, telecharger = false): string { return this.api.url(`/evaluations/${id}/pdf${telecharger ? '?telecharger=1' : ''}`); }

  // ---------------------------------------------------------------- Réunions
  reunions(stagiaireId?: number): Promise<Reunion[]> { return this.api.get('/reunions', { stagiaireId }); }
  planifierReunion(r: unknown): Promise<Reunion> { return this.api.post('/reunions', r); }
  modifierReunion(id: number, r: unknown): Promise<Reunion> { return this.api.put(`/reunions/${id}`, r); }
  annulerReunion(id: number, motif: string): Promise<Reunion> { return this.api.patch(`/reunions/${id}/annulation`, { motif }); }
  compteRendu(id: number, compteRendu: string): Promise<Reunion> { return this.api.patch(`/reunions/${id}/compte-rendu`, { compteRendu }); }

  // ---------------------------------------------------------------- Messagerie
  contacts(): Promise<Contact[]> { return this.api.get('/messages/contacts'); }
  conversation(role: string, id: number): Promise<Message[]> { return this.api.get('/messages', { role, id }); }
  envoyerMessage(role: string, id: number, contenu: string, piece: File | null): Promise<Message> {
    if (piece) {
      const f = new FormData();
      f.append('destinataireRole', role);
      f.append('destinataireId', String(id));
      f.append('contenu', contenu);
      f.append('pieceJointe', piece);
      return this.api.post('/messages', f);
    }
    return this.api.post('/messages', { destinataireRole: role, destinataireId: id, contenu });
  }
  pieceJointeUrl(id: number): string { return this.api.url(`/messages/${id}/piece-jointe`); }

  // ---------------------------------------------------------------- Notifications
  notifications(): Promise<{ notifications: NotificationApp[]; nonLues: number; messagesNonLus: number }> { return this.api.get('/notifications'); }
  lireNotification(id: number): Promise<{ nonLues: number }> { return this.api.patch(`/notifications/${id}/lecture`); }
  toutLire(): Promise<{ nonLues: number }> { return this.api.patch('/notifications/lecture'); }

  // ---------------------------------------------------------------- Administration
  journal(filtres: { action?: string; role?: string; sensibles?: string }): Promise<{ entrees: Activite[]; actions: string[] }> { return this.api.get('/admin/journal', filtres); }
  supervision(): Promise<(Stagiaire & { encadreurs: { id: number; nom: string }[]; derniereNote: number | null; livrablesValides: number })[]> { return this.api.get('/admin/supervision'); }
  chargeEncadreurs(): Promise<ChargeEncadreur[]> { return this.api.get('/admin/charge-encadreurs'); }
  activites(stagiaireId: number): Promise<Activite[]> { return this.api.get(`/stagiaires/${stagiaireId}/activites`); }
}
