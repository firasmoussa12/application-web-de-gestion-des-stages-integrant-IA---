import { Injectable, inject, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { Filiere } from '../models/filiere.model';
import { Stagiaire } from '../models/stagiaire.model';
import { Encadreur, LienActivation } from '../models/encadreur.model';
import { Sujet } from '../models/sujet.model';
import { ResultatRecommandation, TableauAnalyses } from '../models/recommandation.model';
import { Affectation } from '../models/suivi.model';
import { API_URL } from './api.config';
import { ApiService } from './api.service';
import { AuthService } from './auth.service';

export type TypeFichier = 'cv' | 'rapport' | 'projet';

/**
 * Données de référence de l'application, chargées selon le rôle :
 * - visiteur : filières (formulaire d'inscription)
 * - stagiaire : lui-même, ses encadreurs, ses sujets + sujets disponibles
 * - encadreur : ses stagiaires, lui-même, sujets de ses stagiaires + propositions
 * - administrateur : tout
 * Le serveur applique ces mêmes règles : ce filtrage n'est pas une sécurité côté client.
 */
@Injectable({ providedIn: 'root' })
export class DataService {
  private api = inject(ApiService);
  private auth = inject(AuthService);

  filieres = signal<Filiere[]>([]);
  stagiaires = signal<Stagiaire[]>([]);
  encadreurs = signal<Encadreur[]>([]);
  sujets = signal<Sujet[]>([]);

  chargementTermine = signal<boolean>(false);
  erreurChargement = signal<string | null>(null);

  private initialisation: Promise<void> = Promise.resolve();

  async ready(): Promise<void> {
    await this.initialisation;
  }

  /** (Re)charge toutes les données autorisées pour l'utilisateur courant. */
  charger(): Promise<void> {
    this.initialisation = this.chargerToutesLesDonnees();
    return this.initialisation;
  }

  vider(): void {
    this.stagiaires.set([]);
    this.encadreurs.set([]);
    this.sujets.set([]);
  }

  private async chargerToutesLesDonnees(): Promise<void> {
    this.chargementTermine.set(false);
    this.erreurChargement.set(null);
    try {
      await this.recharger();
    } catch (error) {
      if (error instanceof HttpErrorResponse && error.status === 0) {
        this.erreurChargement.set(`Impossible de contacter le backend PHP (${API_URL}). Vérifiez qu'Apache est démarré et que ce dossier existe dans htdocs.`);
      } else if (error instanceof HttpErrorResponse && error.status >= 500) {
        this.erreurChargement.set(this.messageErreur(error, 'Erreur du serveur PHP. Consultez backend/storage/logs/app.log.'));
      }
    } finally {
      this.chargementTermine.set(true);
    }
  }

  async recharger(): Promise<void> {
    this.filieres.set(await this.api.get<Filiere[]>('/filieres'));
    if (!this.auth.isLoggedIn()) {
      this.vider();
      return;
    }
    const [stagiaires, encadreurs, sujets] = await Promise.all([
      this.api.get<Stagiaire[]>('/stagiaires'),
      this.api.get<Encadreur[]>('/encadreurs'),
      this.api.get<Sujet[]>('/sujets'),
    ]);
    this.stagiaires.set(stagiaires);
    this.encadreurs.set(encadreurs);
    this.sujets.set(sujets);
  }

  messageErreur(error: unknown, parDefaut = 'Une erreur est survenue. Merci de réessayer.'): string {
    return ApiService.message(error, parDefaut);
  }

  // ---------------------------------------------------------------- Filières
  getFiliere(id: number): Filiere | undefined { return this.filieres().find((f) => f.id === id); }
  getFiliereNom(id: number): string { return this.getFiliere(id)?.nom ?? 'Inconnue'; }
  nbStagiairesFiliere(filiereId: number): number { return this.stagiaires().filter((s) => s.filiereId === filiereId).length; }

  async addFiliere(filiere: Omit<Filiere, 'id'>): Promise<void> { await this.api.post('/filieres', filiere); await this.recharger(); }
  async updateFiliere(filiere: Filiere): Promise<void> { await this.api.put(`/filieres/${filiere.id}`, filiere); await this.recharger(); }
  async deleteFiliere(id: number): Promise<void> { await this.api.delete(`/filieres/${id}`); await this.recharger(); }

  // -------------------------------------------------------------- Stagiaires
  getStagiaire(id: number): Stagiaire | undefined { return this.stagiaires().find((s) => s.id === id); }
  emailPris(email: string, ignoreId: number | null = null): boolean {
    const cible = email.trim().toLowerCase();
    return this.stagiaires().some((s) => s.email.toLowerCase() === cible && s.id !== ignoreId);
  }

  /** URL d'un fichier privé (CV, dernier rapport, dernier projet) : le serveur vérifie les droits. */
  fichierUrl(stagiaireId: number, type: TypeFichier, telecharger = false): string {
    return `${API_URL}/stagiaires/${stagiaireId}/fichiers/${type}${telecharger ? '?telecharger=1' : ''}`;
  }

  cvUrl(stagiaire: Stagiaire | undefined | null): string | null {
    return stagiaire?.cv ? this.fichierUrl(stagiaire.id, 'cv') : null;
  }

  async deposerCv(stagiaireId: number, fichier: File): Promise<void> {
    const formData = new FormData();
    formData.append('cv', fichier);
    await this.api.post(`/stagiaires/${stagiaireId}/cv`, formData);
    await this.recharger();
  }

  /** Dépôt d'une nouvelle version d'un livrable par le stagiaire connecté. */
  async deposerLivrable(_stagiaireId: number, type: 'projet' | 'rapport', fichier: File, commentaire = ''): Promise<void> {
    const formData = new FormData();
    formData.append('type', type);
    formData.append('fichier', fichier);
    if (commentaire) formData.append('commentaire', commentaire);
    await this.api.post('/livrables', formData);
    await this.recharger();
  }

  async addStagiaire(stagiaire: Omit<Stagiaire, 'id' | 'statut' | 'cv'>, cvFile: File | null = null): Promise<{ cvErreur: string | null }> {
    const cree = await this.api.post<Stagiaire>('/stagiaires', stagiaire);
    return this.deposerCvApres(cree.id, cvFile);
  }

  private async deposerCvApres(id: number, cvFile: File | null): Promise<{ cvErreur: string | null }> {
    let cvErreur: string | null = null;
    if (cvFile) {
      try {
        await this.deposerCv(id, cvFile);
      } catch (e) {
        cvErreur = this.messageErreur(e, "Le CV n'a pas pu être enregistré.");
      }
    }
    await this.recharger();
    return { cvErreur };
  }

  async demanderInscription(stagiaire: Omit<Stagiaire, 'id' | 'statut' | 'cv'>, cvFile: File, securite: { question: string; reponse: string }): Promise<void> {
    const formData = new FormData();
    formData.append('nom', stagiaire.nom);
    formData.append('prenom', stagiaire.prenom);
    formData.append('filiereId', String(stagiaire.filiereId));
    formData.append('email', stagiaire.email);
    formData.append('password', stagiaire.password ?? '');
    formData.append('question', securite.question);
    formData.append('reponse', securite.reponse);
    formData.append('cv', cvFile);
    await this.api.post('/inscription', formData);
  }

  async updateStagiaire(stagiaire: Omit<Stagiaire, 'cv'>, cvFile: File | null = null): Promise<{ cvErreur: string | null }> {
    await this.api.put(`/stagiaires/${stagiaire.id}`, stagiaire);
    return this.deposerCvApres(stagiaire.id, cvFile);
  }

  async deleteStagiaire(id: number): Promise<void> { await this.api.delete(`/stagiaires/${id}`); await this.recharger(); }
  async accepterStagiaire(id: number): Promise<void> { await this.api.patch(`/stagiaires/${id}/statut`, { statut: 'accepte' }); await this.recharger(); }
  async refuserStagiaire(id: number): Promise<void> { await this.api.patch(`/stagiaires/${id}/statut`, { statut: 'refuse' }); await this.recharger(); }

  async modifierStage(id: number, stage: { dateDebutStage: string | null; dateFinStage: string | null; statutStage: string }): Promise<void> {
    await this.api.patch(`/stagiaires/${id}/stage`, stage);
    await this.recharger();
  }

  // -------------------------------------------------- Analyse des CV (API Gemini, via le backend PHP)
  recommanderSujets(stagiaireId: number, forcer = false): Promise<ResultatRecommandation> {
    return this.api.post<ResultatRecommandation>(`/stagiaires/${stagiaireId}/analyse`, { forcer });
  }

  derniereAnalyse(stagiaireId: number): Promise<ResultatRecommandation | null> {
    return this.api.get<ResultatRecommandation | null>(`/stagiaires/${stagiaireId}/analyse`);
  }

  tableauAnalyses(): Promise<TableauAnalyses> {
    return this.api.get<TableauAnalyses>('/analyses');
  }

  // -------------------------------------------------------------- Encadreurs
  getEncadreur(id: number): Encadreur | undefined { return this.encadreurs().find((e) => e.id === id); }

  /** Encadreurs actuellement affectés à un stagiaire. */
  getEncadreursByStagiaire(stagiaireId: number): Encadreur[] {
    return this.encadreurs().filter((e) => (e.stagiaireIds ?? []).includes(stagiaireId));
  }

  /** Encadreurs actifs ayant encore de la capacité. */
  getEncadreursDisponibles(): Encadreur[] {
    return this.encadreurs().filter((e) => e.etatCompte !== 'desactive' && (e.nbStagiaires ?? 0) < (e.capaciteMax ?? 99));
  }

  async addEncadreur(encadreur: Partial<Encadreur>): Promise<{ encadreur: Encadreur; activation: LienActivation }> {
    const r = await this.api.post<{ encadreur: Encadreur; activation: LienActivation }>('/encadreurs', encadreur);
    await this.recharger();
    return r;
  }

  async updateEncadreur(encadreur: Partial<Encadreur> & { id: number }): Promise<void> {
    await this.api.put(`/encadreurs/${encadreur.id}`, encadreur);
    await this.recharger();
  }

  async deleteEncadreur(id: number): Promise<void> { await this.api.delete(`/encadreurs/${id}`); await this.recharger(); }

  async activerEncadreur(id: number, actif: boolean): Promise<void> { await this.api.patch(`/encadreurs/${id}/activation`, { actif }); await this.recharger(); }

  async permissionsEncadreur(id: number, p: { voirAnalyses: boolean; proposerSujets: boolean; capaciteMax: number }): Promise<void> {
    await this.api.patch(`/encadreurs/${id}/permissions`, p);
    await this.recharger();
  }

  lienActivation(id: number): Promise<LienActivation> {
    return this.api.post<LienActivation>(`/encadreurs/${id}/lien-activation`);
  }

  // ------------------------------------------------------------ Affectations
  affectations(filtres: { stagiaireId?: number; encadreurId?: number } = {}): Promise<Affectation[]> {
    return this.api.get<Affectation[]>('/affectations', filtres);
  }

  async affecter(encadreurId: number, stagiaireIds: number[], forcer = false): Promise<void> {
    await this.api.post('/affectations', { encadreurId, stagiaireIds, forcer });
    await this.recharger();
  }

  async assignerEncadreur(encadreurId: number, stagiaireId: number): Promise<void> {
    await this.affecter(encadreurId, [stagiaireId], true);
  }

  async reaffecter(stagiaireId: number, ancienEncadreurId: number, nouveauEncadreurId: number, motif: string): Promise<void> {
    await this.api.post('/affectations/reaffectation', { stagiaireId, ancienEncadreurId, nouveauEncadreurId, motif });
    await this.recharger();
  }

  async terminerAffectation(affectationId: number, motif = ''): Promise<void> {
    await this.api.delete(`/affectations/${affectationId}`, { motif });
    await this.recharger();
  }

  /** Termine l'affectation active entre un encadreur et un stagiaire. */
  async retirerEncadreur(encadreurId: number, stagiaireId: number): Promise<void> {
    const actives = (await this.affectations({ stagiaireId })).filter((a) => a.active && a.encadreurId === encadreurId);
    for (const a of actives) {
      await this.api.delete(`/affectations/${a.id}`, { motif: "Retrait par l'administrateur" });
    }
    await this.recharger();
  }

  // ------------------------------------------------------------------ Sujets
  getSujetsByStagiaire(stagiaireId: number): Sujet[] { return this.sujets().filter((s) => s.stagiaireId === stagiaireId); }
  getSujetsDisponibles(): Sujet[] { return this.sujets().filter((s) => s.stagiaireId === null && (s.statutValidation ?? 'approuve') === 'approuve'); }
  getSujet(id: number): Sujet | undefined { return this.sujets().find((s) => s.id === id); }

  async addSujet(sujet: Partial<Sujet>): Promise<string> {
    const r = await this.api.postAvecMessage<Sujet>('/sujets', sujet);
    await this.recharger();
    return r.message ?? 'Sujet enregistré.';
  }

  async updateSujet(sujet: Partial<Sujet> & { id: number }): Promise<void> { await this.api.put(`/sujets/${sujet.id}`, sujet); await this.recharger(); }
  async deleteSujet(id: number): Promise<void> { await this.api.delete(`/sujets/${id}`); await this.recharger(); }
  async assignerSujet(sujetId: number, stagiaireId: number): Promise<void> { await this.api.patch(`/sujets/${sujetId}/attribution`, { stagiaireId }); await this.recharger(); }
  async retirerSujet(sujetId: number): Promise<void> { await this.api.patch(`/sujets/${sujetId}/attribution`, { stagiaireId: null }); await this.recharger(); }

  async validerSujet(sujetId: number, decision: 'approuve' | 'refuse', motif = ''): Promise<void> {
    await this.api.patch(`/sujets/${sujetId}/validation`, { decision, motif });
    await this.recharger();
  }
}
