export interface CompetenceNiveau {
  nom: string;
  // 0 à 100 (analyses historiques uniquement)
  niveau: number;
}

export interface CompetenceDetaillee extends CompetenceNiveau {
  categorie: string;
  preuve: string;
}

/** Compétence reconnue dans le texte du CV grâce au référentiel explicite (aucun réseau de neurones). */
export interface CompetenceExtraite {
  nom: string;
  domaines: string[];
  occurrences: number;
}

/** Probabilité Softmax d'une classe, moyennée sur les pages du CV (classification du document). */
export interface ProbabiliteClasse {
  classe: string;
  libelle: string;
  // 0 à 1
  probabilite: number;
}

/** Résultat de l'ancien modèle CNN (analyses historiques uniquement). */
export interface ResultatCnn {
  entraine: boolean;
  version: string | null;
  classePredite: string | null;
  libellePredit: string | null;
  confiance: number | null;
  // Vrai si le modèle est entraîné, la confiance ≥ seuil et le document est classé comme CV
  fiable: boolean;
  seuil: number | null;
  pagesAnalysees: number;
  nbPagesDocument: number;
  rendu: 'pdf' | 'libreoffice' | 'simplifie';
  probabilites: ProbabiliteClasse[];
}

/** Critères notés sur 100 par Gemini pour un sujet. */
export interface CriteresGemini {
  competences: number;
  experience: number;
  formation: number;
}

/** Décomposition du score de compatibilité. */
export interface DetailsScore {
  // 'hybride' : critères calculés par le serveur + score prédit par le MLP TensorFlow/Keras (actuel)
  // 'gemini' : ancienne analyse (formule pondérée) · absent : ancienne analyse CNN
  moteur?: 'gemini' | 'hybride';
  criteres?: CriteresGemini;
  poids?: CriteresGemini;
  // Analyses hybrides : score brut du réseau de neurones (0 à 1)
  modele?: string;
  scoreModele?: number;
  nbExigences: number;
  nbCommunes: number;
  // 0 à 1 : part des compétences exigées présentes dans le profil
  couverture: number;
  // Anciennes analyses CNN uniquement
  adequationDomaine?: number | null;
  poidsCompetences?: number;
  poidsDomaine?: number;
  domainesSujet?: string[];
}

export interface MethodeScore {
  formule: string;
  description: string;
  poidsCompetences?: number;
  poidsDomaine?: number;
  poidsExperience?: number;
  moteur?: 'gemini' | 'hybride';
  reseau?: string;
  cnnUtilise: boolean;
}

export interface RecommandationSujet {
  sujetId: number | null;
  sujetTitre: string;
  rang: number;
  // Compatibilité profil / sujet, de 0 à 100 (formule explicite calculée par le serveur)
  score: number;
  raison: string;
  competencesCommunes: string[];
  competencesManquantes: string[];
  exigences: string[];
  // null pour les analyses historiques
  detailsScore: DetailsScore | null;
}

export interface ProfilDetaille {
  domainePrincipal: string;
  niveau: string;
  anneesExperience: number;
  competences: CompetenceDetaillee[];
  langages: string[];
  frameworks: string[];
  experiences: { intitule: string; organisation: string; periode: string; description: string }[];
  formations: { diplome: string; etablissement: string; periode: string }[];
  langues: { langue: string; niveau: string }[];
  softSkills: string[];
}

export interface ResultatRecommandation {
  analyseId: number;
  stagiaireId: number;
  date: string;
  modele: string;
  source: 'texte' | 'pdf' | 'cache';
  demandeePar: 'admin' | 'stagiaire';
  nbSujetsAnalyses: number;
  cvAnalyse: boolean;
  // Le CV a été remplacé depuis cette analyse
  cvModifieDepuis: boolean;
  // 'gemini' : API Google Gemini (actuel) · 'cnn' et 'historique' : analyses conservées des anciens moteurs
  moteur: 'gemini' | 'cnn' | 'historique';
  statut: 'ok' | 'verification_requise' | null;
  raisonsVerification: string[];
  texteLisible: boolean;
  cnn: ResultatCnn | null;
  competencesExtraites: CompetenceExtraite[];
  domainesCompetences: { domaine: string; libelle: string; nbCompetences: number }[];
  methodeScore: MethodeScore | null;
  profil: string;
  synthese: string;
  // Analyses Gemini et historiques (niveaux 0-100)
  competences: CompetenceNiveau[];
  profilDetaille: ProfilDetaille | null;
  recommandations: RecommandationSujet[];
  message?: string;
}

export interface AnalyseResume {
  analyseId: number;
  stagiaireId: number;
  nom: string;
  prenom: string;
  statut: string;
  filiereId: number;
  date: string;
  modele: string;
  moteur: 'gemini' | 'cnn' | 'historique';
  statutAnalyse: 'ok' | 'verification_requise' | null;
  demandeePar: 'admin' | 'stagiaire';
  nbAnalyses: number;
  domainePrincipal: string;
  niveau: string;
  competencesCles: string[];
  meilleurSujetId: number | null;
  meilleurSujetTitre: string | null;
  meilleurScore: number | null;
}

/** Configuration de l'analyse par Gemini (la clé API n'est jamais transmise au navigateur). */
export interface ConfigurationIa {
  moteur?: 'gemini';
  // Clé GEMINI_API_KEY renseignée côté serveur
  serviceDisponible: boolean;
  modeleEntraine: boolean;
  modele: string;
  version: string | null;
  dateEntrainement: string | null;
  // Métriques mesurées sur le jeu de test lors de l'entraînement
  evaluation: { accuracyParCv: number | null; accuracyParPage: number | null; macroF1: number | null } | null;
  classes: { id: string; libelle: string }[];
  seuilConfiance: number | null;
  quotaParHeure: number;
  message: string;
}

export interface TableauAnalyses {
  analyses: AnalyseResume[];
  statistiques: {
    totalAnalyses: number;
    stagiairesAnalyses: number;
    analysesSemaine: number;
    scoreMoyenTop: number | null;
  };
  configuration: ConfigurationIa;
}
