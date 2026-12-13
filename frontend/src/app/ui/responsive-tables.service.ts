import { Injectable, NgZone, inject } from '@angular/core';

/**
 * Tableaux adaptés au mobile, sans modifier chaque gabarit :
 * recopie l'en-tête de chaque colonne dans l'attribut data-label des cellules.
 * Sous 640 px, le CSS (responsive.css) affiche chaque ligne comme une carte
 * « libellé : valeur », ce qui supprime le défilement horizontal.
 */
@Injectable({ providedIn: 'root' })
export class ResponsiveTablesService {
  private zone = inject(NgZone);
  private planifie = false;

  demarrer(): void {
    if (typeof MutationObserver === 'undefined') return;
    this.zone.runOutsideAngular(() => {
      const obs = new MutationObserver(() => this.planifier());
      obs.observe(document.body, { childList: true, subtree: true });
      this.planifier();
    });
  }

  private planifier(): void {
    if (this.planifie) return;
    this.planifie = true;
    requestAnimationFrame(() => {
      this.planifie = false;
      document.querySelectorAll<HTMLTableElement>('table.table').forEach((t) => this.etiqueter(t));
    });
  }

  private etiqueter(table: HTMLTableElement): void {
    const entetes = Array.from(table.querySelectorAll('thead th')).map((th) => (th.textContent || '').trim());
    if (!entetes.length) return;
    table.classList.add('table-responsive');
    table.querySelectorAll('tbody tr').forEach((tr) => {
      let col = 0;
      Array.from(tr.children).forEach((cellule) => {
        const td = cellule as HTMLTableCellElement;
        const libelle = entetes[col] ?? '';
        if (td.colSpan > 1) td.classList.add('td-full');
        else if (td.getAttribute('data-label') !== libelle) td.setAttribute('data-label', libelle);
        col += td.colSpan || 1;
      });
    });
  }
}
