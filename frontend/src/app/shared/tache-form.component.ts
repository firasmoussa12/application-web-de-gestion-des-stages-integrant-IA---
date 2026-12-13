import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, OnInit, Output, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Priorite, Tache } from '../models/suivi.model';
import { SujetEtape } from '../models/sujet.model';
import { ApiService } from '../services/api.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { ModalComponent } from './modal.component';
import { PRIORITES } from './libelles';
import { IconComponent } from '../ui/icon.component';

/** Création / modification d'une tâche (encadreur). */
@Component({
  selector: 'app-tache-form',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, ModalComponent],
  template: `
    <app-modal [titre]="tache ? 'Modifier la tâche' : 'Nouvelle tâche'" [sousTitre]="stagiaireNom" (fermer)="fermer.emit()">
      <form class="form" (ngSubmit)="enregistrer()" id="form-tache">
        <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
        <div class="field" [class.invalid]="details()['titre']">
          <label for="t-titre">Titre <span class="req">*</span></label>
          <input id="t-titre" name="titre" [(ngModel)]="m.titre" maxlength="200" required placeholder="Ex. Rédiger le cahier des charges">
        </div>
        <div class="field">
          <label for="t-desc">Description <span class="opt">(facultatif)</span></label>
          <textarea id="t-desc" name="description" [(ngModel)]="m.description" rows="3" maxlength="5000"></textarea>
        </div>
        <div class="field">
          <label for="t-obj">Objectifs attendus <span class="opt">(facultatif)</span></label>
          <textarea id="t-obj" name="objectifs" [(ngModel)]="m.objectifs" rows="2" maxlength="3000" placeholder="Résultat attendu, critères d'acceptation…"></textarea>
        </div>
        <div class="form-grid">
          <div class="field" [class.invalid]="details()['dateLimite']">
            <label for="t-date">Date limite</label>
            <input id="t-date" type="date" name="dateLimite" [(ngModel)]="m.dateLimite">
          </div>
          <div class="field">
            <label for="t-prio">Priorité <span class="req">*</span></label>
            <select id="t-prio" name="priorite" [(ngModel)]="m.priorite">
              <option *ngFor="let p of priorites" [value]="p.cle">{{ p.libelle }}</option>
            </select>
          </div>
          <div class="field span-2" *ngIf="etapes.length">
            <label for="t-etape">Étape du sujet</label>
            <select id="t-etape" name="etapeId" [(ngModel)]="m.etapeId">
              <option [ngValue]="null">— Aucune —</option>
              <option *ngFor="let e of etapes" [ngValue]="e.id">{{ e.ordre }}. {{ e.titre }}</option>
            </select>
          </div>
        </div>
      </form>
      <ng-container pied>
        <button type="button" class="btn-secondary" (click)="fermer.emit()">Annuler</button>
        <button type="submit" form="form-tache" class="btn" [disabled]="envoi() || !m.titre.trim()">
          <app-icon [name]="envoi() ? 'loader-circle spin' : 'check'"></app-icon> {{ tache ? 'Enregistrer' : 'Créer la tâche' }}
        </button>
      </ng-container>
    </app-modal>
  `,
})
export class TacheFormComponent implements OnInit {
  @Input({ required: true }) stagiaireId!: number;
  @Input() stagiaireNom = '';
  @Input() tache: Tache | null = null;
  @Input() etapes: SujetEtape[] = [];
  @Output() fermer = new EventEmitter<void>();
  @Output() enregistre = new EventEmitter<Tache>();

  private suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  priorites = PRIORITES;
  envoi = signal(false);
  erreur = signal('');
  details = signal<Record<string, string>>({});
  m = { titre: '', description: '', objectifs: '', dateLimite: '', priorite: 'moyenne' as Priorite, etapeId: null as number | null };

  ngOnInit(): void {
    if (this.tache) {
      const t = this.tache;
      this.m = { titre: t.titre, description: t.description ?? '', objectifs: t.objectifs ?? '', dateLimite: t.dateLimite ?? '', priorite: t.priorite, etapeId: t.etapeId };
    }
  }

  async enregistrer(): Promise<void> {
    this.envoi.set(true);
    this.erreur.set('');
    const corps = { ...this.m, dateLimite: this.m.dateLimite || null };
    try {
      const t = this.tache
        ? await this.suivi.modifierTache(this.tache.id, { ...corps, statut: this.tache.statut })
        : await this.suivi.creerTache(this.stagiaireId, corps);
      this.ns.succes(this.tache ? 'Tâche modifiée' : 'Tâche créée', 'Le stagiaire a été notifié.');
      this.enregistre.emit(t);
    } catch (e) {
      this.erreur.set(ApiService.message(e));
      this.details.set(ApiService.details(e));
    } finally {
      this.envoi.set(false);
    }
  }
}
