/** Petites fonctions d'affichage communes à plusieurs pages. */
export function initiales(p: { prenom?: string; nom?: string }): string {
  return (((p.prenom ?? '')[0] ?? '') + ((p.nom ?? '')[0] ?? '')).toUpperCase() || '?';
}

export function libelleStatut(statut: string): string {
  return statut === 'accepte' ? 'Accepté' : statut === 'refuse' ? 'Refusé' : 'En attente';
}

/** Même seuils partout : ≥ 75 très compatible, ≥ 50 compatible. */
export function niveauScore(score: number | null | undefined): 'fort' | 'moyen' | 'faible' {
  const s = score ?? 0;
  return s >= 75 ? 'fort' : s >= 50 ? 'moyen' : 'faible';
}

export function libelleScore(score: number): string {
  const n = niveauScore(score);
  return n === 'fort' ? 'Très compatible' : n === 'moyen' ? 'Compatible' : 'Peu compatible';
}

/** Recherche simple insensible à la casse et aux accents. */
export function normaliser(texte: string): string {
  return texte.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

export function correspond(recherche: string, ...champs: (string | null | undefined)[]): boolean {
  const q = normaliser(recherche);
  return !q || normaliser(champs.filter(Boolean).join(' ')).includes(q);
}

/** Validation d'adresse email (le serveur refait la vérification). */
export function emailValide(email: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.trim());
}

/**
 * Export CSV (séparateur « ; », BOM pour Excel).
 * Les cellules commençant par = + - @ sont neutralisées (injection de formules).
 */
export function telechargerCsv(nomFichier: string, lignes: string[][]): void {
  const cellule = (c: string) => {
    let v = c ?? '';
    if (/^[=+\-@\t\r]/.test(v)) {
      v = "'" + v;
    }
    return `"${v.replace(/"/g, '""')}"`;
  };
  const csv = lignes.map((l) => l.map(cellule).join(';')).join('\r\n');
  const url = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = nomFichier;
  document.body.appendChild(a);
  a.click();
  a.remove();
  // Révocation différée : une révocation immédiate annule le téléchargement sur certains navigateurs
  setTimeout(() => URL.revokeObjectURL(url), 1500);
}
