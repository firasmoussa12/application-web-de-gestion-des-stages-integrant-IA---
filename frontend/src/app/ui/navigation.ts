/** Menus de navigation par rôle (icônes Lucide). */
export interface Lien { to: string; label: string; icon: string; badge?: 'attente' | 'messages' | 'proposes'; }
export interface Groupe { titre: string; liens: Lien[]; }

const MENU_ADMIN: Groupe[] = [
  {
    titre: 'Pilotage',
    liens: [
      { to: '/tableau-de-bord', label: 'Tableau de bord', icon: 'layout-dashboard' },
      { to: '/supervision', label: 'Suivi des stages', icon: 'chart-no-axes-combined' },
      { to: '/inscriptions', label: 'Inscriptions', icon: 'inbox', badge: 'attente' },
      { to: '/assistant-ia', label: 'Analyses IA', icon: 'sparkles' },
      { to: '/rapports', label: 'Livrables', icon: 'folder-open' },
      { to: '/evaluations', label: 'Évaluations', icon: 'award' },
    ],
  },
  {
    titre: 'Gestion',
    liens: [
      { to: '/stagiaires', label: 'Stagiaires', icon: 'graduation-cap' },
      { to: '/encadreurs', label: 'Encadreurs', icon: 'users' },
      { to: '/affectations', label: 'Affectations', icon: 'network' },
      { to: '/sujets', label: 'Sujets de stage', icon: 'book-open', badge: 'proposes' },
      { to: '/filieres', label: 'Filières', icon: 'layers' },
    ],
  },
  {
    titre: 'Communication',
    liens: [
      { to: '/messages', label: 'Messagerie', icon: 'message-circle-more', badge: 'messages' },
      { to: '/journal', label: "Journal d'activité", icon: 'shield-check' },
      { to: '/mon-compte', label: 'Mon compte', icon: 'circle-user' },
    ],
  },
];

const MENU_ENCADREUR: Groupe[] = [
  {
    titre: 'Encadrement',
    liens: [
      { to: '/encadreur/dashboard', label: 'Tableau de bord', icon: 'layout-dashboard' },
      { to: '/encadreur/stagiaires', label: 'Mes stagiaires', icon: 'graduation-cap' },
      { to: '/encadreur/taches', label: 'Tâches', icon: 'kanban' },
      { to: '/encadreur/livrables', label: 'Livrables', icon: 'folder-open' },
      { to: '/encadreur/evaluations', label: 'Évaluations', icon: 'award' },
    ],
  },
  {
    titre: 'Organisation',
    liens: [
      { to: '/encadreur/sujets', label: 'Sujets', icon: 'book-open' },
      { to: '/encadreur/reunions', label: 'Réunions', icon: 'calendar-days' },
      { to: '/encadreur/messages', label: 'Messagerie', icon: 'message-circle-more', badge: 'messages' },
      { to: '/mon-compte', label: 'Mon profil', icon: 'circle-user' },
    ],
  },
];

const MENU_STAGIAIRE: Groupe[] = [
  {
    titre: 'Mon stage',
    liens: [
      { to: '/dashboard', label: 'Mon espace', icon: 'layout-dashboard' },
      { to: '/stagiaire/taches', label: 'Mes tâches', icon: 'kanban' },
      { to: '/stagiaire/livrables', label: 'Mes livrables', icon: 'folder-open' },
      { to: '/stagiaire/evaluations', label: 'Mes évaluations', icon: 'award' },
    ],
  },
  {
    titre: 'Communication',
    liens: [
      { to: '/stagiaire/reunions', label: 'Réunions', icon: 'calendar-days' },
      { to: '/stagiaire/messages', label: 'Messagerie', icon: 'message-circle-more', badge: 'messages' },
      { to: '/mon-compte', label: 'Mon compte', icon: 'circle-user' },
    ],
  },
];

export const MENUS: Record<string, Groupe[]> = { admin: MENU_ADMIN, encadreur: MENU_ENCADREUR, stagiaire: MENU_STAGIAIRE };
