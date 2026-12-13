import { CommonModule } from '@angular/common';
import { Component, Input } from '@angular/core';
import { Activite } from '../models/suivi.model';
import { relatif } from './libelles';
import { IconComponent } from '../ui/icon.component';

const ICONES: Record<string, string> = {
  tache: 'list-checks', livrable: 'folder', evaluation: 'award', reunion: 'calendar-days',
  sujet: 'book-open', affectation: 'users', stagiaire: 'user', encadreur: 'id-card',
};

/** Fil chronologique des activités (journal d'un stagiaire ou de l'encadrement). */
@Component({
  selector: 'app-activites',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <ol class="activity" *ngIf="activites.length; else vide">
      <li *ngFor="let a of activites">
        <span class="activity-dot" [attr.data-role]="a.acteurRole"><app-icon [name]="icone(a)"></app-icon></span>
        <div>
          <p>{{ a.description }}</p>
          <small class="muted">{{ a.acteurNom || 'Système' }} · {{ relatif(a.date) }}</small>
        </div>
      </li>
    </ol>
    <ng-template #vide><div class="empty-mini"><app-icon name="history"></app-icon><p>Aucune activité enregistrée pour le moment.</p></div></ng-template>
  `,
})
export class ActivitesComponent {
  @Input() activites: Activite[] = [];
  relatif = relatif;
  icone(a: Activite): string {
    return ICONES[a.cibleType ?? ''] ?? (a.action.startsWith('connexion') ? 'log-in' : 'dot');
  }
}
