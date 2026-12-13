import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, computed, signal } from '@angular/core';
import { StatutTache, Tache } from '../models/suivi.model';
import { STATUTS_TACHE, dateCourte, joursRestants, libellePriorite } from './libelles';
import { IconComponent } from '../ui/icon.component';

export interface Deplacement { tache: Tache; statut: StatutTache; }

/**
 * Tableau Kanban des tâches (5 colonnes). Glisser-déposer + boutons accessibles.
 * Les transitions autorisées dépendent du rôle ; le serveur les revérifie.
 */
@Component({
  selector: 'app-kanban',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="kanban">
      <section class="kanban-col" *ngFor="let c of colonnes" [attr.data-ton]="c.ton"
               [class.drop-ok]="survol() === c.cle && peutDeposer(c.cle)"
               (dragover)="survolCol($event, c.cle)" (dragleave)="survol.set(null)" (drop)="deposer($event, c.cle)">
        <header class="kanban-head">
          <span><app-icon [name]="c.icone"></app-icon> {{ c.libelle }}</span>
          <b class="count">{{ parStatut()[c.cle].length }}</b>
        </header>
        <div class="kanban-list">
          <article class="kanban-card" *ngFor="let t of parStatut()[c.cle]; trackBy: suivi" [attr.draggable]="role !== 'admin'"
                   (dragstart)="glisse = t" (dragend)="glisse = null; survol.set(null)" (click)="ouvrir.emit(t)"
                   (keydown.enter)="ouvrir.emit(t)" tabindex="0" [class.late]="t.enRetard" [attr.aria-label]="t.titre">
            <div class="kc-top">
              <span class="prio" [attr.data-p]="t.priorite">{{ libellePriorite(t.priorite) }}</span>
              <span class="kc-com" *ngIf="t.nbCommentaires"><app-icon name="message-square-text"></app-icon> {{ t.nbCommentaires }}</span>
            </div>
            <h4>{{ t.titre }}</h4>
            <p class="kc-etape" *ngIf="t.etapeTitre"><app-icon name="signpost"></app-icon> {{ t.etapeTitre }}</p>
            <footer>
              <span *ngIf="afficherStagiaire && t.stagiaireNom" class="kc-who"><span class="avatar avatar-xs">{{ initiales(t.stagiaireNom) }}</span>{{ t.stagiaireNom }}</span>
              <span *ngIf="t.dateLimite" class="kc-date" [class.danger]="t.enRetard" [class.soon]="!t.enRetard && proche(t)">
                <app-icon [name]="t.enRetard ? 'triangle-alert' : 'calendar'"></app-icon> {{ dateCourte(t.dateLimite) }}
              </span>
            </footer>
          </article>
          <p class="kanban-empty" *ngIf="!parStatut()[c.cle].length">Aucune tâche</p>
        </div>
      </section>
    </div>
  `,
})
export class KanbanComponent {
  @Input() set taches(v: Tache[]) { this.liste.set(v ?? []); }
  @Input() role: 'encadreur' | 'stagiaire' | 'admin' = 'stagiaire';
  @Input() afficherStagiaire = false;
  @Output() ouvrir = new EventEmitter<Tache>();
  @Output() deplacer = new EventEmitter<Deplacement>();

  colonnes = STATUTS_TACHE;
  liste = signal<Tache[]>([]);
  survol = signal<StatutTache | null>(null);
  glisse: Tache | null = null;
  libellePriorite = libellePriorite;
  dateCourte = dateCourte;

  parStatut = computed(() => {
    const groupes = Object.fromEntries(STATUTS_TACHE.map((s) => [s.cle, [] as Tache[]])) as Record<StatutTache, Tache[]>;
    const poids = { critique: 0, haute: 1, moyenne: 2, basse: 3 };
    for (const t of this.liste()) groupes[t.statut]?.push(t);
    for (const k of Object.keys(groupes) as StatutTache[]) {
      groupes[k].sort((a, b) => (a.dateLimite ?? '9999').localeCompare(b.dateLimite ?? '9999') || poids[a.priorite] - poids[b.priorite]);
    }
    return groupes;
  });

  suivi = (_: number, t: Tache) => t.id;

  initiales(nom: string): string {
    const m = nom.trim().split(/\s+/);
    return ((m[0]?.[0] ?? '') + (m.length > 1 ? m[m.length - 1][0] : '')).toUpperCase();
  }

  proche(t: Tache): boolean {
    const j = joursRestants(t.dateLimite);
    return j !== null && j <= 3 && t.statut !== 'terminee';
  }

  /** Transitions autorisées par glisser-déposer. */
  peutDeposer(statut: StatutTache): boolean {
    const t = this.glisse;
    if (!t || t.statut === statut || t.statut === 'terminee' && this.role === 'stagiaire') return false;
    if (this.role === 'stagiaire') {
      if (t.statut === 'en_attente_validation') return false;
      return statut === 'a_faire' || statut === 'en_cours' || statut === 'en_attente_validation';
    }
    return this.role === 'encadreur';
  }

  survolCol(e: DragEvent, statut: StatutTache): void {
    if (this.peutDeposer(statut)) {
      e.preventDefault();
      this.survol.set(statut);
    }
  }

  deposer(e: DragEvent, statut: StatutTache): void {
    e.preventDefault();
    const t = this.glisse;
    this.survol.set(null);
    this.glisse = null;
    if (t && t.statut !== statut) this.deplacer.emit({ tache: t, statut });
  }
}
