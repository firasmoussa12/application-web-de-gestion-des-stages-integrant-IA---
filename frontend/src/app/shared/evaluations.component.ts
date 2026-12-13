import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Criteres, Evaluation } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { ModalComponent } from './modal.component';
import { CRITERES, dateCourte, mention } from './libelles';
import { IconComponent } from '../ui/icon.component';

const VIDE: Criteres = { qualiteTechnique: 10, respectDelais: 10, autonomie: 10, communication: 10, assiduite: 10, qualiteRapport: 10, qualiteProjet: 10, atteinteObjectifs: 10 };

/** Historique des évaluations + saisie (encadreur) + export PDF. */
@Component({
  selector: 'app-evaluations',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, ModalComponent],
  template: `
    <div class="section-head" *ngIf="role === 'encadreur' && stagiaireId">
      <p class="muted small">Huit critères notés sur 20 ; la note globale est la moyenne calculée par le serveur.</p>
      <button type="button" class="btn btn-sm" (click)="nouvelle()"><app-icon name="plus"></app-icon> Nouvelle évaluation</button>
    </div>

    <div class="eval-list" *ngIf="evaluations.length; else vide">
      <article class="eval-card" *ngFor="let e of evaluations">
        <header>
          <div class="eval-score" [attr.data-niveau]="e.noteGlobale >= 14 ? 'fort' : e.noteGlobale >= 10 ? 'moyen' : 'faible'">
            <b>{{ e.noteGlobale | number: '1.0-2' : 'fr-FR' }}</b><small>/20</small>
          </div>
          <div class="eval-titre">
            <h4>Évaluation {{ e.type === 'finale' ? 'finale' : 'intermédiaire' }} <span class="muted">· {{ mention(e.noteGlobale) }}</span></h4>
            <small class="muted">{{ afficherStagiaire ? (e.stagiaireNom + ' · ') : '' }}{{ e.encadreurNom || 'Encadreur' }} · {{ dateCourte(e.creeLe) }}</small>
          </div>
          <span class="badge" [ngClass]="e.publiee ? 'badge-success' : 'badge-warning'" *ngIf="role !== 'stagiaire'">{{ e.publiee ? 'Publiée' : 'Brouillon' }}</span>
        </header>
        <div class="criteres">
          <div class="critere" *ngFor="let c of criteres">
            <span>{{ c.libelle }}</span>
            <div class="bar"><span [style.width.%]="e.criteres[c.cle] * 5" [attr.data-niveau]="e.criteres[c.cle] >= 14 ? 'fort' : e.criteres[c.cle] >= 10 ? 'moyen' : 'faible'"></span></div>
            <b>{{ e.criteres[c.cle] | number: '1.0-2' : 'fr-FR' }}</b>
          </div>
        </div>
        <section class="eval-text"><h5>Appréciation générale</h5><p class="pre">{{ e.appreciation }}</p></section>
        <section class="eval-text" *ngIf="e.recommandations"><h5>Recommandations</h5><p class="pre">{{ e.recommandations }}</p></section>
        <footer class="eval-actions">
          <a class="btn-ghost btn-sm" [href]="suivi.evaluationPdfUrl(e.id)" target="_blank" rel="noopener"><app-icon name="file-text"></app-icon> Voir la fiche PDF</a>
          <a class="btn-ghost btn-sm" [href]="suivi.evaluationPdfUrl(e.id, true)"><app-icon name="download"></app-icon> Télécharger</a>
          <ng-container *ngIf="role === 'encadreur'">
            <button type="button" class="btn-secondary btn-sm" (click)="editer(e)"><app-icon name="pencil"></app-icon> Modifier</button>
            <button type="button" class="btn-sm" [ngClass]="e.publiee ? 'btn-secondary' : 'btn-success'" (click)="publier(e)" [disabled]="occupe()">
              <app-icon [name]="e.publiee ? 'eye-off' : 'send'"></app-icon> {{ e.publiee ? 'Retirer la publication' : 'Publier au stagiaire' }}
            </button>
            <button type="button" class="btn-icon danger" *ngIf="!e.publiee" (click)="supprimer(e)" aria-label="Supprimer le brouillon" title="Supprimer le brouillon"><app-icon name="trash-2"></app-icon></button>
          </ng-container>
        </footer>
      </article>
    </div>
    <ng-template #vide>
      <div class="empty-state"><app-icon name="award"></app-icon>{{ role === 'stagiaire' ? 'Aucune évaluation publiée pour le moment.' : 'Aucune évaluation saisie.' }}</div>
    </ng-template>

    <app-modal *ngIf="formulaire()" [titre]="edition ? 'Modifier l\\'évaluation' : 'Nouvelle évaluation'" [sousTitre]="stagiaireNom" [large]="true" (fermer)="formulaire.set(false)">
      <form class="form" id="form-eval" (ngSubmit)="enregistrer()">
        <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
        <div class="segmented">
          <button type="button" [class.active]="m.type === 'intermediaire'" (click)="m.type = 'intermediaire'">Intermédiaire</button>
          <button type="button" [class.active]="m.type === 'finale'" (click)="m.type = 'finale'">Finale</button>
        </div>
        <div class="slider-grid">
          <div class="slider" *ngFor="let c of criteres">
            <label [for]="'c-' + c.cle"><b>{{ c.libelle }}</b><small class="muted">{{ c.aide }}</small></label>
            <div class="slider-row">
              <input type="range" [id]="'c-' + c.cle" [name]="c.cle" min="0" max="20" step="0.5" [(ngModel)]="m.criteres[c.cle]">
              <output>{{ m.criteres[c.cle] | number: '1.1-1' : 'fr-FR' }}</output>
            </div>
          </div>
        </div>
        <div class="note-preview">Note globale estimée : <b>{{ moyenne() | number: '1.0-2' : 'fr-FR' }} / 20</b> · {{ mention(moyenne()) }}</div>
        <div class="field">
          <label for="appr">Appréciation générale <span class="req">*</span></label>
          <textarea id="appr" name="appreciation" rows="4" [(ngModel)]="m.appreciation" minlength="10" maxlength="5000" required></textarea>
        </div>
        <div class="field">
          <label for="reco">Recommandations <span class="opt">(facultatif)</span></label>
          <textarea id="reco" name="recommandations" rows="3" [(ngModel)]="m.recommandations" maxlength="5000"></textarea>
        </div>
        <label class="checkbox"><input type="checkbox" name="publier" [(ngModel)]="m.publier"> Publier immédiatement au stagiaire (il sera notifié)</label>
      </form>
      <ng-container pied>
        <button type="button" class="btn-secondary" (click)="formulaire.set(false)">Annuler</button>
        <button type="submit" form="form-eval" class="btn" [disabled]="occupe() || m.appreciation.trim().length < 10"><app-icon name="check"></app-icon> Enregistrer</button>
      </ng-container>
    </app-modal>
  `,
})
export class EvaluationsComponent {
  @Input() evaluations: Evaluation[] = [];
  @Input() role: 'encadreur' | 'stagiaire' | 'admin' = 'stagiaire';
  @Input() stagiaireId: number | null = null;
  @Input() stagiaireNom = '';
  @Input() afficherStagiaire = false;
  @Output() change = new EventEmitter<void>();

  suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  criteres = CRITERES;
  mention = mention;
  dateCourte = dateCourte;
  formulaire = signal(false);
  occupe = signal(false);
  erreur = signal('');
  edition: Evaluation | null = null;
  m = { type: 'intermediaire' as 'intermediaire' | 'finale', criteres: { ...VIDE }, appreciation: '', recommandations: '', publier: false };

  moyenne(): number {
    const v = Object.values(this.m.criteres).map(Number);
    return Math.round((v.reduce((a, b) => a + b, 0) / v.length) * 100) / 100;
  }

  nouvelle(): void {
    this.edition = null;
    this.m = { type: 'intermediaire', criteres: { ...VIDE }, appreciation: '', recommandations: '', publier: false };
    this.erreur.set('');
    this.formulaire.set(true);
  }

  editer(e: Evaluation): void {
    this.edition = e;
    this.m = { type: e.type, criteres: { ...e.criteres }, appreciation: e.appreciation, recommandations: e.recommandations ?? '', publier: e.publiee };
    this.erreur.set('');
    this.formulaire.set(true);
  }

  async enregistrer(): Promise<void> {
    this.occupe.set(true);
    try {
      if (this.edition) {
        await this.suivi.modifierEvaluation(this.edition.id, this.m);
      } else {
        await this.suivi.creerEvaluation(this.stagiaireId!, this.m);
      }
      this.ns.succes('Évaluation enregistrée', this.m.publier ? 'Publiée au stagiaire.' : 'Enregistrée en brouillon.');
      this.formulaire.set(false);
      this.change.emit();
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async publier(e: Evaluation): Promise<void> {
    this.occupe.set(true);
    try {
      await this.suivi.publierEvaluation(e.id, !e.publiee);
      this.ns.succes(e.publiee ? 'Publication retirée' : 'Évaluation publiée');
      this.change.emit();
    } catch (err) {
      this.ns.erreur('Action impossible', ApiService.message(err));
    } finally {
      this.occupe.set(false);
    }
  }

  async supprimer(e: Evaluation): Promise<void> {
    if (!(await this.ns.confirmer('Supprimer ce brouillon ?', 'Cette évaluation non publiée sera définitivement supprimée.', { confirmer: 'Supprimer', danger: true }))) return;
    try {
      await this.suivi.supprimerEvaluation(e.id);
      this.ns.succes('Brouillon supprimé');
      this.change.emit();
    } catch (err) {
      this.ns.erreur('Suppression impossible', ApiService.message(err));
    }
  }
}
