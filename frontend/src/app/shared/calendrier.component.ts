import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, computed, signal } from '@angular/core';
import { IconComponent } from '../ui/icon.component';

export interface EvenementCalendrier {
  id: string;
  date: string;         // AAAA-MM-JJ[ HH:MM…]
  titre: string;
  type: 'reunion' | 'echeance' | 'jalon';
  ton?: 'info' | 'danger' | 'success' | 'warning' | 'neutre';
  donnees?: unknown;
}

/** Calendrier mensuel interactif (lundi en premier). */
@Component({
  selector: 'app-calendrier',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="cal">
      <header class="cal-head">
        <button type="button" class="btn-icon" (click)="decaler(-1)" aria-label="Mois précédent"><app-icon name="chevron-left"></app-icon></button>
        <h3>{{ titreMois() }}</h3>
        <button type="button" class="btn-icon" (click)="decaler(1)" aria-label="Mois suivant"><app-icon name="chevron-right"></app-icon></button>
        <button type="button" class="btn-ghost btn-sm" (click)="aujourdhui()">Aujourd'hui</button>
      </header>
      <div class="cal-grid" role="grid">
        <div class="cal-dow" *ngFor="let j of jours" role="columnheader">{{ j }}</div>
        <div class="cal-day" *ngFor="let c of cases()" [class.out]="!c.duMois" [class.today]="c.aujourdhui" role="gridcell"
             (click)="jour.emit(c.iso)">
          <span class="cal-num">{{ c.num }}</span>
          <button type="button" class="cal-evt" *ngFor="let e of c.evenements.slice(0, 3)" [attr.data-type]="e.type" [attr.data-ton]="e.ton"
                  (click)="$event.stopPropagation(); choisir.emit(e)" [title]="e.titre">
            <span *ngIf="heure(e) as h" class="cal-time">{{ h }}</span>{{ e.titre }}
          </button>
          <span class="cal-more" *ngIf="c.evenements.length > 3">+{{ c.evenements.length - 3 }}</span>
        </div>
      </div>
      <footer class="cal-legend">
        <span><i class="dot" data-type="reunion"></i> Réunion</span>
        <span><i class="dot" data-type="echeance"></i> Échéance de tâche</span>
        <span><i class="dot" data-type="jalon"></i> Début / fin du stage</span>
      </footer>
    </div>
  `,
})
export class CalendrierComponent {
  @Input() set evenements(v: EvenementCalendrier[]) { this.evts.set(v ?? []); }
  @Output() choisir = new EventEmitter<EvenementCalendrier>();
  @Output() jour = new EventEmitter<string>();

  jours = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
  evts = signal<EvenementCalendrier[]>([]);
  mois = signal(new Date(new Date().getFullYear(), new Date().getMonth(), 1));

  titreMois = computed(() => {
    const t = this.mois().toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
    return t.charAt(0).toUpperCase() + t.slice(1);
  });

  cases = computed(() => {
    const m = this.mois();
    const premier = new Date(m.getFullYear(), m.getMonth(), 1);
    const decalage = (premier.getDay() + 6) % 7;
    const debut = new Date(premier);
    debut.setDate(1 - decalage);
    const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const auj = iso(new Date());
    const parJour = new Map<string, EvenementCalendrier[]>();
    for (const e of this.evts()) {
      const k = e.date.slice(0, 10);
      parJour.set(k, [...(parJour.get(k) ?? []), e]);
    }
    for (const l of parJour.values()) l.sort((a, b) => a.date.localeCompare(b.date));
    return Array.from({ length: 42 }, (_, i) => {
      const d = new Date(debut);
      d.setDate(debut.getDate() + i);
      const k = iso(d);
      return { iso: k, num: d.getDate(), duMois: d.getMonth() === m.getMonth(), aujourdhui: k === auj, evenements: parJour.get(k) ?? [] };
    });
  });

  heure(e: EvenementCalendrier): string {
    return e.date.length > 10 ? e.date.slice(11, 16) : '';
  }

  decaler(n: number): void {
    const m = this.mois();
    this.mois.set(new Date(m.getFullYear(), m.getMonth() + n, 1));
  }

  aujourdhui(): void {
    const d = new Date();
    this.mois.set(new Date(d.getFullYear(), d.getMonth(), 1));
  }
}
