import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, OnInit, Output, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Commentaire, Tache } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { ModalComponent } from './modal.component';
import { dateCourte, joursRestants, libellePriorite, libelleStatutTache, relatif } from './libelles';
import { IconComponent } from '../ui/icon.component';

/** Détail d'une tâche : description, fil de commentaires, actions selon le rôle. */
@Component({
  selector: 'app-tache-detail',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, ModalComponent],
  template: `
    <app-modal [titre]="t().titre" [sousTitre]="t().stagiaireNom || ''" [tiroir]="true" (fermer)="fermer.emit()">
      <div class="detail-grid">
        <div class="chips">
          <span class="badge no-dot" [ngClass]="'st-' + t().statut">{{ libelleStatutTache(t().statut) }}</span>
          <span class="prio" [attr.data-p]="t().priorite">Priorité {{ libellePriorite(t().priorite) | lowercase }}</span>
          <span class="chip" *ngIf="t().dateLimite" [class.danger]="t().enRetard">
            <app-icon name="calendar"></app-icon> {{ dateCourte(t().dateLimite) }}
            <ng-container *ngIf="t().statut !== 'terminee'"> · {{ restant() }}</ng-container>
          </span>
          <span class="chip" *ngIf="t().etapeTitre"><app-icon name="signpost"></app-icon> {{ t().etapeTitre }}</span>
        </div>
        <section *ngIf="t().description"><h5>Description</h5><p class="pre">{{ t().description }}</p></section>
        <section *ngIf="t().objectifs"><h5>Objectifs</h5><p class="pre">{{ t().objectifs }}</p></section>
        <p class="muted small" *ngIf="t().dateSoumission">Soumise {{ relatif(t().dateSoumission) }}<ng-container *ngIf="t().dateValidation"> · validée {{ relatif(t().dateValidation) }}</ng-container></p>

        <!-- Actions -->
        <div class="action-box" *ngIf="role === 'stagiaire' && t().statut !== 'terminee' && t().statut !== 'en_attente_validation'">
          <button type="button" class="btn-secondary btn-sm" *ngIf="t().statut !== 'en_cours'" (click)="statut('en_cours')" [disabled]="occupe()"><app-icon name="play"></app-icon> Commencer</button>
          <div class="field">
            <label for="soumission">Message pour l'encadreur <span class="opt">(facultatif)</span></label>
            <textarea id="soumission" rows="2" [(ngModel)]="texteAction" placeholder="Lien vers le travail, remarques…"></textarea>
          </div>
          <button type="button" class="btn" (click)="soumettre()" [disabled]="occupe()"><app-icon name="send"></app-icon> Soumettre pour validation</button>
        </div>
        <div class="alert alert-info" *ngIf="role === 'stagiaire' && t().statut === 'en_attente_validation'"><app-icon name="hourglass"></app-icon> Travail soumis : en attente de la validation de votre encadreur.</div>

        <div class="action-box" *ngIf="role === 'encadreur' && t().statut !== 'terminee'">
          <div class="field">
            <label for="decision">Commentaire de validation / correction</label>
            <textarea id="decision" rows="2" [(ngModel)]="texteAction" placeholder="Obligatoire pour demander une correction"></textarea>
          </div>
          <div class="btn-row">
            <button type="button" class="btn-success" (click)="valider('valider')" [disabled]="occupe()"><app-icon name="circle-check-big"></app-icon> Valider le travail</button>
            <button type="button" class="btn-danger" (click)="valider('corriger')" [disabled]="occupe() || !texteAction.trim()"><app-icon name="rotate-ccw"></app-icon> Demander une correction</button>
          </div>
        </div>

        <!-- Commentaires -->
        <section>
          <h5>Échanges ({{ commentaires().length }})</h5>
          <ol class="thread" *ngIf="commentaires().length; else aucun">
            <li *ngFor="let c of commentaires()" [attr.data-type]="c.type" [class.mine]="c.auteurRole === role">
              <div class="thread-head"><b>{{ c.auteurNom }}</b> <span class="badge no-dot" *ngIf="c.type !== 'commentaire'">{{ libelleType(c.type) }}</span><small class="muted">{{ relatif(c.creeLe) }}</small></div>
              <p class="pre">{{ c.contenu }}</p>
            </li>
          </ol>
          <ng-template #aucun><p class="muted small">Aucun échange pour le moment.</p></ng-template>
          <form class="comment-form" (ngSubmit)="commenter()">
            <label class="sr-only" for="commentaire">Ajouter un commentaire</label>
            <input id="commentaire" name="commentaire" [(ngModel)]="nouveauCommentaire" maxlength="3000" placeholder="Ajouter un commentaire…">
            <button type="submit" class="btn btn-sm" [disabled]="!nouveauCommentaire.trim() || occupe()"><app-icon name="send"></app-icon></button>
          </form>
        </section>
      </div>
      <ng-container pied>
        <ng-container *ngIf="role === 'encadreur'">
          <button type="button" class="btn-danger btn-sm" (click)="supprimer()" [disabled]="occupe()"><app-icon name="trash-2"></app-icon> Supprimer</button>
          <button type="button" class="btn-secondary btn-sm" (click)="modifier.emit(t())"><app-icon name="pencil"></app-icon> Modifier</button>
        </ng-container>
        <button type="button" class="btn-ghost btn-sm" (click)="fermer.emit()">Fermer</button>
      </ng-container>
    </app-modal>
  `,
})
export class TacheDetailComponent implements OnInit {
  @Input({ required: true }) set tache(v: Tache) { this.t.set(v); }
  @Input() role: 'encadreur' | 'stagiaire' | 'admin' = 'stagiaire';
  @Output() fermer = new EventEmitter<void>();
  @Output() change = new EventEmitter<Tache | null>();
  @Output() modifier = new EventEmitter<Tache>();

  private suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  t = signal<Tache>(null as unknown as Tache);
  commentaires = signal<Commentaire[]>([]);
  occupe = signal(false);
  texteAction = '';
  nouveauCommentaire = '';
  dateCourte = dateCourte;
  relatif = relatif;
  libellePriorite = libellePriorite;
  libelleStatutTache = libelleStatutTache;

  async ngOnInit(): Promise<void> {
    try {
      this.commentaires.set(await this.suivi.commentaires(this.t().id));
    } catch { /* affiché vide */ }
  }

  restant(): string {
    const j = joursRestants(this.t().dateLimite);
    if (j === null) return '';
    return j < 0 ? `${-j} jour(s) de retard` : j === 0 ? "aujourd'hui" : `dans ${j} jour(s)`;
  }

  libelleType(t: string): string {
    return ({ soumission: 'Soumission', validation: 'Validation', correction: 'Correction' } as Record<string, string>)[t] ?? t;
  }

  private async executer(action: () => Promise<Tache | null>, succes: string): Promise<void> {
    this.occupe.set(true);
    try {
      const t = await action();
      if (t) this.t.set({ ...this.t(), ...t });
      this.texteAction = '';
      this.commentaires.set(await this.suivi.commentaires(this.t().id).catch(() => this.commentaires()));
      this.ns.succes(succes);
      this.change.emit(t);
    } catch (e) {
      this.ns.erreur('Action impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  statut(statut: 'en_cours' | 'a_faire'): Promise<void> {
    return this.executer(() => this.suivi.modifierTache(this.t().id, { statut }), 'Statut mis à jour');
  }

  soumettre(): Promise<void> {
    return this.executer(() => this.suivi.soumettreTache(this.t().id, this.texteAction), 'Tâche soumise à votre encadreur');
  }

  valider(decision: 'valider' | 'corriger'): Promise<void> {
    return this.executer(() => this.suivi.validerTache(this.t().id, decision, this.texteAction), decision === 'valider' ? 'Tâche validée' : 'Correction demandée');
  }

  async commenter(): Promise<void> {
    const texte = this.nouveauCommentaire.trim();
    if (!texte) return;
    this.occupe.set(true);
    try {
      this.commentaires.set(await this.suivi.commenter(this.t().id, texte));
      this.nouveauCommentaire = '';
      this.t.set({ ...this.t(), nbCommentaires: this.commentaires().length });
      this.change.emit(this.t());
    } catch (e) {
      this.ns.erreur('Commentaire non envoyé', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async supprimer(): Promise<void> {
    if (!(await this.ns.confirmer('Supprimer cette tâche ?', 'Ses commentaires seront aussi supprimés. Cette action est définitive.', { confirmer: 'Supprimer', danger: true }))) return;
    this.occupe.set(true);
    try {
      await this.suivi.supprimerTache(this.t().id);
      this.ns.succes('Tâche supprimée');
      this.change.emit(null);
      this.fermer.emit();
    } catch (e) {
      this.ns.erreur('Suppression impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }
}
