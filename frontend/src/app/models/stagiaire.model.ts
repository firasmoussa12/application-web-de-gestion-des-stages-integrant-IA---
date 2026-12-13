export type StatutStagiaire = 'en_attente' | 'accepte' | 'refuse';
export type StatutStage = 'non_demarre' | 'en_cours' | 'termine' | 'suspendu';

export interface Progression {
  pourcentage: number;
  total: number;
  terminees: number;
  enRetard: number;
  aucuneTache: boolean;
}

export interface Stagiaire {
  id: number;
  nom: string;
  prenom: string;
  filiereId: number;
  filiereNom?: string | null;
  niveau?: string | null;
  // L'email sert d'identifiant de connexion
  email: string;
  telephone?: string | null;
  // Uniquement envoyé au serveur (création / changement) : jamais renvoyé par l'API.
  password?: string;
  statut: StatutStagiaire;
  // Chemin relatif du CV stocké côté serveur (privé), ou null.
  cv?: string | null;
  // Dernières versions des livrables de fin de stage
  projetZip?: string | null;
  rapport?: string | null;
  dateDebutStage?: string | null;
  dateFinStage?: string | null;
  statutStage?: StatutStage;
  derniereActivite?: string | null;
  creeLe?: string | null;
  encadreurIds?: number[];
  progression?: Progression;
}
