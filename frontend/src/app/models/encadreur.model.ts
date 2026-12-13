export type EtatCompte = 'en_attente_activation' | 'actif' | 'desactive';

export interface Encadreur {
  id: number;
  nom: string;
  prenom: string;
  fonction: string;
  specialite?: string | null;
  email: string;
  telephone: string;
  bureau?: string | null;
  // Stagiaires actuellement affectés (table affectations)
  stagiaireIds: number[];
  // Champs réservés à l'administrateur (et à l'encadreur lui-même)
  actif?: boolean;
  compteActive?: boolean;
  etatCompte?: EtatCompte;
  capaciteMax?: number;
  nbStagiaires?: number;
  permissions?: { voirAnalyses: boolean; proposerSujets: boolean };
  derniereConnexion?: string | null;
  creeLe?: string | null;
}

export interface LienActivation {
  lien: string;
  type: 'activation' | 'reinitialisation';
  expireDans: string;
  emailEnvoye: boolean;
}
