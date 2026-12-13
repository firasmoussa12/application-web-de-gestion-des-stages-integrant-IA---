import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, computed, signal } from '@angular/core';
import { Tache } from '../models/suivi.model';
import { STATUTS_TACHE, dateCourte, libellePriorite } from './libelles';
import { IconComponent } from '../ui/icon.component';

interface Jalon { date: string; type: 'debut' | 'fin' | 'tache' | 'aujourdhui'; tache?: Tache; libelle: string; }

/** Vue chronologique du stage : début, échéances des tâches, aujourd'hui, fin. */
@Component({
  selector: 'app-timeline-taches',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="tl" *ngIf="jalons().length; else vide">
      <div class="tl-item" *ngFor="let j of jalons()" [attr.data-type]="j.type"
           [attr.data-statut]="j.tache?.statut" [class.late]="j.tache?.enRetard">
        <span class="tl-date">{{ dateCourte(j.date) }}</span>
        <span class="tl-dot"></span>
        <div class="tl-body" (click)="j.tache && ouvrir.emit(j.tache)" [class.clickable]="!!j.tache">
          <ng-container *ngIf="j.tache as t; else marqueur">
            <b>{{ t.titre }}</b>
            <div class="tl-meta">
              <span class="badge no-dot" [ngClass]="'st-' + t.statut">{{ statut(t) }}</span>
              <span class="prio" [attr.data-p]="t.priorite">{{ libellePriorite(t.priorite) }}</span>
              <span *ngIf="afficherStagiaire && t.stagiaireNom" class="muted small">{{ t.stagiaireNom }}</span>
              <span *ngIf="t.enRetard" class="text-danger small"><app-icon name="triangle-alert"></app-icon> En retard</span>
            </div>
          </ng-container>
          <ng-template #marqueur><b class="tl-marker">{{ j.libelle }}</b></ng-template>
        </div>
      </div>
      <p class="muted small mt-sm" *ngIf="sansDate().length">{{ sansDate().length }} tâche(s) sans date limite (visibles dans le Kanban).</p>
    </div>
    <ng-template #vide><div class="empty-mini"><app-icon name="calendar-days"></app-icon><p>Aucune échéance à afficher.</p></div></ng-template>
  `,
})
export class TimelineTachesComponent {
  @Input() set taches(v: Tache[]) { this.liste.set(v ?? []); }
  @Input() set debut(v: string | null | undefined) { this.dDebut.set(v ?? null); }
  @Input() set fin(v: string | null | undefined) { this.dFin.set(v ?? null); }
  @Input() afficherStagiaire = false;
  @Output() ouvrir = new EventEmitter<Tache>();

  liste = signal<Tache[]>([]);
  dDebut = signal<string | null>(null);
  dFin = signal<string | null>(null);
  dateCourte = dateCourte;
  libellePriorite = libellePriorite;

  sansDate = computed(() => this.liste().filter((t) => !t.dateLimite));

  jalons = computed<Jalon[]>(() => {
    const j: Jalon[] = this.liste().filter((t) => t.dateLimite).map((t) => ({ date: t.dateLimite!, type: 'tache' as const, tache: t, libelle: t.titre }));
    if (j.length === 0 && !this.dDebut()) return [];
    if (this.dDebut()) j.push({ date: this.dDebut()!, type: 'debut', libelle: 'Début du stage' });
    if (this.dFin()) j.push({ date: this.dFin()!, type: 'fin', libelle: 'Fin du stage' });
    j.push({ date: new Date().toISOString().slice(0, 10), type: 'aujourdhui', libelle: "Aujourd'hui" });
    const ordre = { debut: 0, aujourdhui: 1, tache: 2, fin: 3 };
    return j.sort((a, b) => a.date.localeCompare(b.date) || ordre[a.type] - ordre[b.type]);
  });

  statut(t: Tache): string {
    return STATUTS_TACHE.find((s) => s.cle === t.statut)?.libelle ?? t.statut;
  }
}
