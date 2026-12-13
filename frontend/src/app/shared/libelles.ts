/** Libellés, couleurs et formats partagés par les trois espaces. */
import { Priorite, StatutLivrable, StatutReunion, StatutTache } from '../models/suivi.model';

export const STATUTS_TACHE: { cle: StatutTache; libelle: string; icone: string; ton: string }[] = [
  { cle: 'a_faire', libelle: 'À faire', icone: 'circle', ton: 'neutre' },
  { cle: 'en_cours', libelle: 'En cours', icone: 'circle-play', ton: 'info' },
  { cle: 'en_attente_validation', libelle: 'En attente de validation', icone: 'hourglass', ton: 'warning' },
  { cle: 'a_corriger', libelle: 'À corriger', icone: 'rotate-ccw', ton: 'danger' },
  { cle: 'terminee', libelle: 'Terminée', icone: 'circle-check', ton: 'success' },
];

export function libelleStatutTache(s: StatutTache): string {
  return STATUTS_TACHE.find((x) => x.cle === s)?.libelle ?? s;
}

export const PRIORITES: { cle: Priorite; libelle: string }[] = [
  { cle: 'basse', libelle: 'Basse' },
  { cle: 'moyenne', libelle: 'Moyenne' },
  { cle: 'haute', libelle: 'Haute' },
  { cle: 'critique', libelle: 'Critique' },
];

export function libellePriorite(p: Priorite): string {
  return PRIORITES.find((x) => x.cle === p)?.libelle ?? p;
}

export const STATUTS_LIVRABLE: Record<StatutLivrable, { libelle: string; badge: string; icone: string }> = {
  depose: { libelle: 'En attente de validation', badge: 'badge-warning', icone: 'hourglass' },
  valide: { libelle: 'Validé', badge: 'badge-success', icone: 'badge-check' },
  refuse: { libelle: 'Refusé', badge: 'badge-danger', icone: 'octagon-x' },
  modifications_demandees: { libelle: 'Modifications demandées', badge: 'badge-info', icone: 'square-pen' },
};

export const STATUTS_REUNION: Record<StatutReunion, { libelle: string; badge: string }> = {
  planifiee: { libelle: 'Planifiée', badge: 'badge-info' },
  annulee: { libelle: 'Annulée', badge: 'badge-danger' },
  terminee: { libelle: 'Terminée', badge: 'badge-success' },
};

export const STATUTS_STAGE: Record<string, { libelle: string; badge: string }> = {
  non_demarre: { libelle: 'Non démarré', badge: '' },
  en_cours: { libelle: 'En cours', badge: 'badge-info' },
  termine: { libelle: 'Terminé', badge: 'badge-success' },
  suspendu: { libelle: 'Suspendu', badge: 'badge-warning' },
};

export const CRITERES: { cle: keyof import('../models/suivi.model').Criteres; libelle: string; aide: string }[] = [
  { cle: 'qualiteTechnique', libelle: 'Qualité technique', aide: 'Maîtrise des outils, qualité du code et des solutions' },
  { cle: 'respectDelais', libelle: 'Respect des délais', aide: 'Tâches et livrables rendus à temps' },
  { cle: 'autonomie', libelle: 'Autonomie', aide: "Capacité à avancer et à chercher des solutions seul(e)" },
  { cle: 'communication', libelle: 'Communication', aide: 'Clarté des échanges, comptes rendus, réactivité' },
  { cle: 'assiduite', libelle: 'Assiduité', aide: 'Présence, ponctualité, implication' },
  { cle: 'qualiteRapport', libelle: 'Qualité du rapport', aide: 'Structure, rédaction, rigueur' },
  { cle: 'qualiteProjet', libelle: 'Qualité du projet réalisé', aide: 'Fonctionnalités, robustesse, documentation' },
  { cle: 'atteinteObjectifs', libelle: 'Atteinte des objectifs', aide: 'Objectifs du sujet atteints' },
];

export function mention(note: number): string {
  return note >= 16 ? 'Très bien' : note >= 14 ? 'Bien' : note >= 12 ? 'Assez bien' : note >= 10 ? 'Passable' : 'Insuffisant';
}

export const ICONES_NOTIFICATION: Record<string, string> = {
  tache: 'list-checks',
  livrable: 'folder-check',
  evaluation: 'award',
  reunion: 'calendar-days',
  message: 'message-circle-more',
  sujet: 'book-open',
  affectation: 'users',
  commentaire: 'message-square-text',
  inscription: 'user-plus',
  compte: 'shield-check',
  stage: 'briefcase-business',
};

/** Date relative lisible (« il y a 3 h », « dans 2 jours »). */
export function relatif(date: string | null | undefined): string {
  if (!date) return '—';
  const d = new Date(date.replace(' ', 'T'));
  const diff = (Date.now() - d.getTime()) / 1000;
  const abs = Math.abs(diff);
  const futur = diff < 0;
  const f = (n: number, u: string) => (futur ? `dans ${n} ${u}` : `il y a ${n} ${u}`);
  if (abs < 60) return futur ? 'dans un instant' : "à l'instant";
  if (abs < 3600) return f(Math.round(abs / 60), 'min');
  if (abs < 86400) return f(Math.round(abs / 3600), 'h');
  if (abs < 86400 * 30) {
    const j = Math.round(abs / 86400);
    return f(j, j > 1 ? 'jours' : 'jour');
  }
  return d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function dateCourte(date: string | null | undefined): string {
  if (!date) return '—';
  return new Date(date.replace(' ', 'T')).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function dateHeure(date: string | null | undefined): string {
  if (!date) return '—';
  return new Date(date.replace(' ', 'T')).toLocaleString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

export function joursRestants(date: string | null | undefined): number | null {
  if (!date) return null;
  const cible = new Date(date + 'T00:00:00');
  const auj = new Date();
  auj.setHours(0, 0, 0, 0);
  return Math.round((cible.getTime() - auj.getTime()) / 86400000);
}

export function taille(octets: number | null | undefined): string {
  if (!octets) return '';
  return octets > 1048576 ? (octets / 1048576).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(octets / 1024)) + ' Ko';
}

/** Valeur « datetime-local » (AAAA-MM-JJTHH:MM) à partir d'une date MySQL. */
export function versDatetimeLocal(date: string | null | undefined): string {
  return date ? date.replace(' ', 'T').slice(0, 16) : '';
}
