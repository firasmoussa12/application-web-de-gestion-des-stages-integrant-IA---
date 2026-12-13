import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Livrable } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { FileDropComponent } from './file-drop.component';
import { ModalComponent } from './modal.component';
import { STATUTS_LIVRABLE, dateHeure, relatif, taille } from './libelles';
import { IconComponent } from '../ui/icon.component';

const TYPES = [
  { cle: 'rapport' as const, libelle: 'Rapport de stage', icone: 'file-text', accept: '.pdf,.docx,.doc', max: 10 },
  { cle: 'projet' as const, libelle: 'Projet (archive ZIP)', icone: 'file-archive', accept: '.zip', max: 40 },
];

/** Livrables versionnés : dépôt (stagiaire), validation (encadreur), historique des versions. */
@Component({
  selector: 'app-livrables',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, FileDropComponent, ModalComponent],
  template: `
    <div class="grid-2">
      <section class="card" *ngFor="let ty of types">
        <div class="card-header">
          <h3><app-icon [name]="ty.icone"></app-icon> {{ ty.libelle }}</h3>
          <span class="badge" *ngIf="derniere(ty.cle) as d" [ngClass]="statuts[d.statut].badge">{{ statuts[d.statut].libelle }}</span>
          <span class="badge" *ngIf="!derniere(ty.cle)">Non déposé</span>
        </div>
        <div class="card-body">
          <ng-container *ngIf="role === 'stagiaire'">
            <app-file-drop [accept]="ty.accept" [maxMo]="ty.max" [icone]="ty.icone" [disabled]="envoi() !== null"
                           [libelle]="derniere(ty.cle) ? 'Déposer une nouvelle version' : 'Déposer le fichier'"
                           (fichierChange)="choix[ty.cle] = $event"></app-file-drop>
            <div class="upload-actions" *ngIf="choix[ty.cle]">
              <input [(ngModel)]="commentaires[ty.cle]" [name]="'c-' + ty.cle" maxlength="2000" placeholder="Note pour l'encadreur (facultatif)" aria-label="Note pour l'encadreur">
              <button type="button" class="btn btn-sm" (click)="deposer(ty.cle)" [disabled]="envoi() !== null">
                <app-icon [name]="envoi() === ty.cle ? 'loader-circle spin' : 'cloud-upload'"></app-icon> Envoyer
              </button>
            </div>
          </ng-container>

          <ol class="versions" *ngIf="versions(ty.cle).length; else aucun">
            <li *ngFor="let l of versions(ty.cle)" [class.latest]="l === derniere(ty.cle)">
              <div class="v-head">
                <span class="v-num">v{{ l.version }}</span>
                <div class="v-info">
                  <b>{{ l.nomOriginal || (ty.cle === 'projet' ? 'projet.zip' : 'rapport.' + l.extension) }}</b>
                  <small class="muted">Déposé {{ relatif(l.deposeLe) }} <ng-container *ngIf="l.taille">· {{ taille(l.taille) }}</ng-container></small>
                </div>
                <span class="badge" [ngClass]="statuts[l.statut].badge"><app-icon [name]="statuts[l.statut].icone"></app-icon> {{ statuts[l.statut].libelle }}</span>
              </div>
              <p class="v-note" *ngIf="l.commentaire"><app-icon name="message-square-quote"></app-icon> {{ l.commentaire }}</p>
              <div class="v-retour" *ngIf="l.justification || l.observations">
                <p *ngIf="l.justification"><b>Justification :</b> {{ l.justification }}</p>
                <p *ngIf="l.observations"><b>Observations :</b> {{ l.observations }}</p>
                <small class="muted">{{ l.traiteParNom }} · {{ dateHeure(l.traiteLe) }}</small>
              </div>
              <div class="v-actions">
                <a class="btn-ghost btn-sm" *ngIf="l.extension === 'pdf'" [href]="suivi.livrableUrl(l.id)" target="_blank" rel="noopener"><app-icon name="eye"></app-icon> Consulter</a>
                <a class="btn-ghost btn-sm" [href]="suivi.livrableUrl(l.id, true)"><app-icon name="download"></app-icon> Télécharger</a>
                <button type="button" class="btn-secondary btn-sm" *ngIf="role === 'encadreur'" (click)="ouvrirDecision(l)"><app-icon name="clipboard-check"></app-icon> Traiter</button>
              </div>
            </li>
          </ol>
          <ng-template #aucun><p class="muted small mt-sm">Aucune version déposée.</p></ng-template>
        </div>
      </section>
    </div>

    <app-modal *ngIf="decision() as l" [titre]="'Traiter : ' + (l.type === 'rapport' ? 'rapport' : 'projet') + ' v' + l.version" [sousTitre]="l.stagiaireNom || ''" (fermer)="decision.set(null)">
      <form class="form" id="form-decision" (ngSubmit)="traiter(l)">
        <fieldset class="choice-group">
          <legend class="label">Décision</legend>
          <label class="choice" [class.active]="d.decision === 'valide'"><input type="radio" name="decision" value="valide" [(ngModel)]="d.decision"><app-icon name="badge-check"></app-icon> Valider</label>
          <label class="choice" [class.active]="d.decision === 'modifications_demandees'"><input type="radio" name="decision" value="modifications_demandees" [(ngModel)]="d.decision"><app-icon name="square-pen"></app-icon> Demander des modifications</label>
          <label class="choice" [class.active]="d.decision === 'refuse'"><input type="radio" name="decision" value="refuse" [(ngModel)]="d.decision"><app-icon name="octagon-x"></app-icon> Refuser</label>
        </fieldset>
        <div class="field">
          <label for="justif">Justification <span class="req" *ngIf="d.decision !== 'valide'">*</span></label>
          <textarea id="justif" name="justification" rows="3" [(ngModel)]="d.justification" maxlength="3000"></textarea>
        </div>
        <div class="field">
          <label for="obs">Observations <span class="opt">(facultatif)</span></label>
          <textarea id="obs" name="observations" rows="3" [(ngModel)]="d.observations" maxlength="5000"></textarea>
        </div>
      </form>
      <ng-container pied>
        <button type="button" class="btn-secondary" (click)="decision.set(null)">Annuler</button>
        <button type="submit" form="form-decision" class="btn" [disabled]="envoi() !== null || (d.decision !== 'valide' && !d.justification.trim())">Enregistrer la décision</button>
      </ng-container>
    </app-modal>
  `,
})
export class LivrablesComponent {
  @Input() set livrables(v: Livrable[]) { this.liste.set(v ?? []); }
  @Input() role: 'encadreur' | 'stagiaire' | 'admin' = 'stagiaire';
  @Output() change = new EventEmitter<void>();

  suivi = inject(SuiviService);
  private data = inject(DataService);
  private ns = inject(NotificationService);
  types = TYPES;
  statuts = STATUTS_LIVRABLE;
  relatif = relatif;
  dateHeure = dateHeure;
  taille = taille;
  liste = signal<Livrable[]>([]);
  envoi = signal<string | null>(null);
  decision = signal<Livrable | null>(null);
  choix: Record<string, File | null> = { rapport: null, projet: null };
  commentaires: Record<string, string> = { rapport: '', projet: '' };
  d = { decision: 'valide', justification: '', observations: '' };

  parType = computed(() => ({
    rapport: this.liste().filter((l) => l.type === 'rapport').sort((a, b) => b.version - a.version),
    projet: this.liste().filter((l) => l.type === 'projet').sort((a, b) => b.version - a.version),
  }));

  versions(type: 'rapport' | 'projet'): Livrable[] { return this.parType()[type]; }
  derniere(type: 'rapport' | 'projet'): Livrable | undefined { return this.parType()[type][0]; }

  async deposer(type: 'rapport' | 'projet'): Promise<void> {
    const f = this.choix[type];
    if (!f) return;
    this.envoi.set(type);
    try {
      await this.data.deposerLivrable(0, type, f, this.commentaires[type]);
      this.ns.succes(type === 'rapport' ? 'Rapport déposé' : 'Projet déposé', 'Votre encadreur a été notifié.');
      this.choix[type] = null;
      this.commentaires[type] = '';
      this.change.emit();
    } catch (e) {
      this.ns.erreur('Le dépôt a échoué', ApiService.message(e));
    } finally {
      this.envoi.set(null);
    }
  }

  ouvrirDecision(l: Livrable): void {
    this.d = { decision: l.statut === 'depose' ? 'valide' : l.statut, justification: l.justification ?? '', observations: l.observations ?? '' };
    this.decision.set(l);
  }

  async traiter(l: Livrable): Promise<void> {
    this.envoi.set('decision');
    try {
      await this.suivi.traiterLivrable(l.id, this.d.decision, this.d.justification, this.d.observations);
      this.ns.succes('Décision enregistrée', 'Le stagiaire a été notifié.');
      this.decision.set(null);
      this.change.emit();
    } catch (e) {
      this.ns.erreur('Enregistrement impossible', ApiService.message(e));
    } finally {
      this.envoi.set(null);
    }
  }
}
