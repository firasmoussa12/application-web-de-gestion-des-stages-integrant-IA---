import { Encadreur } from './encadreur.model';
import { Progression, Stagiaire } from './stagiaire.model';
import { Sujet } from './sujet.model';

export type StatutTache = 'a_faire' | 'en_cours' | 'en_attente_validation' | 'a_corriger' | 'terminee';
export type Priorite = 'basse' | 'moyenne' | 'haute' | 'critique';

export interface Tache {
  id: number;
  stagiaireId: number;
  stagiaireNom: string | null;
  encadreurId: number | null;
  etapeId: number | null;
  etapeTitre: string | null;
  titre: string;
  description: string | null;
  objectifs: string | null;
  dateLimite: string | null;
  priorite: Priorite;
  statut: StatutTache;
  enRetard: boolean;
  dateSoumission: string | null;
  dateValidation: string | null;
  nbCommentaires: number;
  creeLe: string;
  modifieLe: string;
}

export interface Commentaire {
  id: number;
  tacheId: number;
  tacheTitre?: string;
  auteurRole?: 'admin' | 'encadreur' | 'stagiaire';
  auteurId?: number;
  auteurNom: string;
  type: 'commentaire' | 'soumission' | 'validation' | 'correction';
  contenu: string;
  creeLe: string;
}

export type StatutLivrable = 'depose' | 'valide' | 'refuse' | 'modifications_demandees';

export interface Livrable {
  id: number;
  stagiaireId: number;
  stagiaireNom: string | null;
  type: 'rapport' | 'projet';
  version: number;
  nomOriginal: string | null;
  extension: string;
  taille: number | null;
  commentaire: string | null;
  statut: StatutLivrable;
  observations: string | null;
  justification: string | null;
  traitePar: number | null;
  traiteParNom: string | null;
  traiteLe: string | null;
  deposeLe: string;
}

export interface Criteres {
  qualiteTechnique: number;
  respectDelais: number;
  autonomie: number;
  communication: number;
  assiduite: number;
  qualiteRapport: number;
  qualiteProjet: number;
  atteinteObjectifs: number;
}

export interface Evaluation {
  id: number;
  stagiaireId: number;
  stagiaireNom: string | null;
  encadreurId: number | null;
  encadreurNom: string | null;
  type: 'intermediaire' | 'finale';
  criteres: Criteres;
  noteGlobale: number;
  appreciation: string;
  recommandations: string | null;
  publiee: boolean;
  publieeLe: string | null;
  creeLe: string;
  modifieLe: string;
}

export interface Participant { role: 'admin' | 'encadreur' | 'stagiaire'; id: number; }

export interface Message {
  id: number;
  expediteur: Participant;
  destinataire: Participant;
  deMoi: boolean;
  contenu: string;
  pieceJointe: { nom: string } | null;
  luLe: string | null;
  envoyeLe: string;
}

export interface Contact extends Participant {
  nom: string;
  sousTitre: string | null;
  nonLus: number;
  dernier: Message | null;
}

export type StatutReunion = 'planifiee' | 'annulee' | 'terminee';

export interface Reunion {
  id: number;
  encadreurId: number;
  encadreurNom: string | null;
  stagiaireId: number;
  stagiaireNom: string | null;
  titre: string;
  ordreDuJour: string | null;
  debut: string;
  dureeMinutes: number;
  lieu: string | null;
  lienVisio: string | null;
  statut: StatutReunion;
  motifAnnulation: string | null;
  compteRendu: string | null;
  passee: boolean;
}

export interface NotificationApp {
  id: number;
  type: string;
  titre: string;
  message: string | null;
  lien: string | null;
  lue: boolean;
  creeLe: string;
}

export interface Activite {
  id: number;
  acteurRole: string;
  acteurId: number | null;
  acteurNom: string | null;
  action: string;
  description: string;
  cibleType: string | null;
  cibleId: number | null;
  stagiaireId: number | null;
  sensible: boolean;
  ip?: string | null;
  date: string;
}

export interface Affectation {
  id: number;
  stagiaireId: number;
  encadreurId: number;
  stagiaireNom: string | null;
  encadreurNom: string | null;
  dateDebut: string;
  dateFin: string | null;
  motifFin: string | null;
  active: boolean;
}

export interface SemaineActivite { semaine: string; tachesValidees: number; livrables: number; tachesSoumises: number; }

export interface DashboardEncadreur {
  encadreur: Encadreur;
  indicateurs: {
    stagiaires: number; stagesEnCours: number; stagesTermines: number; livrablesRecus: number; livrablesEnAttente: number;
    tachesTotal: number; tachesTerminees: number; tachesEnRetard: number; tachesAValider: number; progressionMoyenne: number | null; messagesNonLus: number;
  };
  tachesParStatut: Record<StatutTache, number>;
  stagiaires: { id: number; nom: string; filiere: string; statutStage: string; sujet: string | null; progression: Progression; derniereActivite: string | null }[];
  prochainesReunions: Reunion[];
  tachesAValider: Tache[];
  livrablesAExaminer: Livrable[];
  echeances: Tache[];
  activiteHebdo: SemaineActivite[];
  activitesRecentes: Activite[];
}

export interface DashboardStagiaire {
  stagiaire: Stagiaire;
  encadreurs: Encadreur[];
  sujets: Sujet[];
  progression: Progression;
  progressionParEtape: Record<string, Progression | undefined>;
  taches: { parStatut: Record<StatutTache, number>; aFaire: Tache[] };
  echeances: Tache[];
  prochainesReunions: Reunion[];
  commentaires: Commentaire[];
  livrables: Livrable[];
  evaluations: { nombre: number; derniere: Evaluation | null };
  notificationsNonLues: number;
  messagesNonLus: number;
  activites: Activite[];
}

export interface ChargeEncadreur {
  id: number; nom: string; etatCompte: string; stagiaires: number; capacite: number; tauxCharge: number; tachesAValider: number; livrablesEnAttente: number;
}

export interface DashboardAdmin {
  stagiaires: Record<string, number>;
  encadreurs: { total: number; actifs: number; a_activer: number; desactives: number };
  sujets: { total: number; disponibles: number; attribues: number; proposes: number };
  affectations: { actives: number; stagiairesSansEncadreur: number };
  taches: { total: number; terminees: number; enRetard: number; parStatut: Record<StatutTache, number> };
  livrables: { recus: number; en_attente: number; valides: number };
  evaluations: { total: number; publiees: number; moyenne: number | null; distribution: Record<string, number> };
  progressionMoyenne: number | null;
  chargeEncadreurs: ChargeEncadreur[];
  activiteHebdo: SemaineActivite[];
  activitesRecentes: Activite[];
}

export interface FicheStagiaire {
  stagiaire: Stagiaire;
  sujets: Sujet[];
  progressionParEtape: Record<string, Progression | undefined>;
  taches: Tache[];
  livrables: Livrable[];
  evaluations: Evaluation[];
  reunions: Reunion[];
  activites: Activite[];
  coEncadreurs: Encadreur[];
  permissions: { voirAnalyses: boolean };
}

export interface CompetencesStagiaire {
  analyseDisponible: boolean;
  analyse: {
    date: string; moteur: string; statut: string | null; cnn: any; cvModifieDepuis: boolean;
    competencesExtraites: { nom: string; domaines: string[]; occurrences: number }[];
    domainesCompetences: { domaine: string; libelle: string; nbCompetences: number }[];
    competencesHistoriques: { nom: string; niveau: number }[];
  } | null;
  sujet: { id: number; titre: string; competencesRequises: string[] } | null;
  comparaison: { source: 'recommandation_gemini' | 'recommandation_cnn' | 'comparaison_competences_sujet'; score: number | null; communes: string[]; aDevelopper: string[]; exigences: string[] } | null;
}
