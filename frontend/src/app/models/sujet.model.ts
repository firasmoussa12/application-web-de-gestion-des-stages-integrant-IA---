export interface SujetEtape {
  id?: number;
  sujetId?: number;
  ordre?: number;
  titre: string;
  description: string | null;
}

export type StatutValidationSujet = 'approuve' | 'propose' | 'refuse';

export interface Sujet {
  id: number;
  titre: string;
  description: string;
  objectifs?: string | null;
  competencesRequises?: string[];
  recommandations?: string | null;
  // null = sujet ouvert à toutes les filières
  filiereId: number | null;
  filiereNom?: string | null;
  // null = sujet disponible dans le pool
  stagiaireId: number | null;
  stagiaireNom?: string | null;
  statutValidation?: StatutValidationSujet;
  proposePar?: number | null;
  proposeParNom?: string | null;
  motifRefus?: string | null;
  etapes?: SujetEtape[];
  progression?: import('./stagiaire.model').Progression | null;
}
