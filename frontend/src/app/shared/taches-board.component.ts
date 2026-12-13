import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, computed, inject, signal } from '@angular/core';
import { Tache } from '../models/suivi.model';
import { SujetEtape } from '../models/sujet.model';
import { ApiService } from '../services/api.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { Deplacement, KanbanComponent } from './kanban.component';
import { TacheDetailComponent } from './tache-detail.component';
import { TacheFormComponent } from './tache-form.component';
import { TimelineTachesComponent } from './timeline-taches.component';
import { IconComponent } from '../ui/icon.component';

/** Tâches d'un ou plusieurs stagiaires : Kanban, vue chronologique, détail et création. */
@Component({
  selector: 'app-taches-board',
  standalone: true,
  imports: [IconComponent, CommonModule, KanbanComponent, TimelineTachesComponent, TacheDetailComponent, TacheFormComponent],
  template: `
    <div class="board-toolbar">
      <div class="segmented" role="tablist" aria-label="Affichage des tâches">
        <button type="button" [class.active]="vue() === 'kanban'" (click)="vue.set('kanban')"><app-icon name="kanban"></app-icon> Kanban</button>
        <button type="button" [class.active]="vue() === 'timeline'" (click)="vue.set('timeline')"><app-icon name="calendar-range"></app-icon> Chronologie</button>
      </div>
      <div class="board-stats">
        <span><b>{{ stats().terminees }}</b>/{{ stats().total }} validées</span>
        <span *ngIf="stats().retard" class="text-danger"><app-icon name="triangle-alert"></app-icon> {{ stats().retard }} en retard</span>
        <span *ngIf="stats().attente" class="badge badge-warning">{{ stats().attente }} à valider</span>
      </div>
      <button type="button" class="btn btn-sm" *ngIf="role === 'encadreur' && stagiaireId" (click)="formulaire.set({ tache: null })">
        <app-icon name="plus"></app-icon> Nouvelle tâche
      </button>
    </div>

    <app-kanban *ngIf="vue() === 'kanban'" [taches]="taches" [role]="role" [afficherStagiaire]="afficherStagiaire"
                (ouvrir)="selection.set($event)" (deplacer)="deplacer($event)"></app-kanban>
    <app-timeline-taches *ngIf="vue() === 'timeline'" [taches]="taches" [debut]="debut" [fin]="fin" [afficherStagiaire]="afficherStagiaire"
                         (ouvrir)="selection.set($event)"></app-timeline-taches>

    <app-tache-detail *ngIf="selection() as t" [tache]="t" [role]="role" (fermer)="selection.set(null)"
                      (change)="change.emit()" (modifier)="selection.set(null); formulaire.set({ tache: $event })"></app-tache-detail>
    <app-tache-form *ngIf="formulaire() as f" [stagiaireId]="f.tache?.stagiaireId ?? stagiaireId!" [stagiaireNom]="f.tache?.stagiaireNom ?? stagiaireNom"
                    [tache]="f.tache" [etapes]="etapes" (fermer)="formulaire.set(null)" (enregistre)="formulaire.set(null); change.emit()"></app-tache-form>
  `,
})
export class TachesBoardComponent {
  @Input() set taches(v: Tache[]) { this._taches = v ?? []; this.liste.set(this._taches); }
  get taches(): Tache[] { return this._taches; }
  private _taches: Tache[] = [];
  @Input() role: 'encadreur' | 'stagiaire' | 'admin' = 'stagiaire';
  @Input() stagiaireId: number | null = null;
  @Input() stagiaireNom = '';
  @Input() etapes: SujetEtape[] = [];
  @Input() debut: string | null | undefined = null;
  @Input() fin: string | null | undefined = null;
  @Input() afficherStagiaire = false;
  @Output() change = new EventEmitter<void>();

  private suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  vue = signal<'kanban' | 'timeline'>('kanban');
  selection = signal<Tache | null>(null);
  formulaire = signal<{ tache: Tache | null } | null>(null);
  liste = signal<Tache[]>([]);

  stats = computed(() => {
    const l = this.liste();
    return {
      total: l.length,
      terminees: l.filter((t) => t.statut === 'terminee').length,
      retard: l.filter((t) => t.enRetard).length,
      attente: l.filter((t) => t.statut === 'en_attente_validation').length,
    };
  });

  async deplacer({ tache, statut }: Deplacement): Promise<void> {
    try {
      if (this.role === 'stagiaire') {
        if (statut === 'en_attente_validation') {
          await this.suivi.soumettreTache(tache.id, '');
          this.ns.succes('Tâche soumise', 'Votre encadreur a été notifié.');
        } else {
          await this.suivi.modifierTache(tache.id, { statut });
        }
      } else if (statut === 'terminee') {
        await this.suivi.validerTache(tache.id, 'valider', '');
        this.ns.succes('Tâche validée', 'La progression a été recalculée.');
      } else if (statut === 'a_corriger') {
        this.ns.info('Précisez la correction attendue', 'Un commentaire est obligatoire pour demander une correction.');
        this.selection.set(tache);
        return;
      } else {
        await this.suivi.modifierTache(tache.id, {
          titre: tache.titre, description: tache.description, objectifs: tache.objectifs,
          dateLimite: tache.dateLimite, priorite: tache.priorite, etapeId: tache.etapeId, statut,
        });
      }
      this.change.emit();
    } catch (e) {
      this.ns.erreur('Déplacement impossible', ApiService.message(e));
    }
  }
}
