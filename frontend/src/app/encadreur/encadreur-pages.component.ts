import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Evaluation, Livrable, Tache } from '../models/suivi.model';
import { Stagiaire } from '../models/stagiaire.model';
import { Sujet } from '../models/sujet.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { EvaluationsComponent } from '../shared/evaluations.component';
import { LivrablesComponent } from '../shared/livrables.component';
import { ModalComponent } from '../shared/modal.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { ReunionsComponent } from '../shared/reunions.component';
import { TachesBoardComponent } from '../shared/taches-board.component';
import { STATUTS_LIVRABLE, relatif } from '../shared/libelles';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

/** Toutes les tâches des stagiaires encadrés (Kanban global filtrable). */
@Component({
  selector: 'app-encadreur-taches',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, TachesBoardComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Tâches</h1><p class="page-sub">Suivi de toutes les tâches de vos stagiaires. Glissez une carte pour changer son statut.</p></div>
        <div class="page-actions">
          <select [(ngModel)]="filtre" aria-label="Stagiaire"><option [ngValue]="0">Tous mes stagiaires</option><option *ngFor="let s of stagiaires()" [ngValue]="s.id">{{ s.prenom }} {{ s.nom }}</option></select>
        </div>
      </div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <app-taches-board *ngIf="!chargement()" role="encadreur" [taches]="visibles()" [afficherStagiaire]="!filtre"
                        [stagiaireId]="filtre || null" [stagiaireNom]="nom(filtre)" [etapes]="etapes(filtre)" (change)="charger()"></app-taches-board>
      <p class="field-hint mt-sm" *ngIf="!filtre">Choisissez un stagiaire pour créer une nouvelle tâche.</p>
    </div>
  `,
})
export class EncadreurTachesComponent implements OnInit {
  private suivi = inject(SuiviService);
  private data = inject(DataService);
  taches = signal<Tache[]>([]);
  chargement = signal(true);
  filtre = 0;
  stagiaires = computed(() => this.data.stagiaires());

  async ngOnInit(): Promise<void> { await this.charger(); }

  async charger(): Promise<void> {
    try { this.taches.set(await this.suivi.tachesEncadreur()); } finally { this.chargement.set(false); }
  }

  visibles(): Tache[] { return this.filtre ? this.taches().filter((t) => t.stagiaireId === this.filtre) : this.taches(); }
  nom(id: number): string { const s = this.data.getStagiaire(id); return s ? `${s.prenom} ${s.nom}` : ''; }
  etapes(id: number) { return this.data.sujets().filter((s) => s.stagiaireId === id).flatMap((s) => s.etapes ?? []); }
}

/** Livrables reçus de tous les stagiaires encadrés. */
@Component({
  selector: 'app-encadreur-livrables',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, LivrablesComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Livrables</h1><p class="page-sub">Rapports et projets déposés par vos stagiaires, avec l'historique des versions.</p></div>
        <div class="page-actions">
          <div class="segmented">
            <button type="button" [class.active]="filtre() === 'attente'" (click)="filtre.set('attente')">À examiner <b class="count">{{ enAttente().length }}</b></button>
            <button type="button" [class.active]="filtre() === 'tous'" (click)="filtre.set('tous')">Tous</button>
          </div>
        </div>
      </div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <ng-container *ngIf="!chargement()">
        <div class="empty-state card" *ngIf="!groupes().length"><app-icon name="inbox"></app-icon>{{ filtre() === 'attente' ? 'Aucun livrable en attente de validation.' : 'Aucun livrable déposé.' }}</div>
        <section class="group" *ngFor="let g of groupes()">
          <h2 class="section-title"><span class="avatar">{{ g.nom[0] }}</span> {{ g.nom }} <a class="small" [routerLink]="['/encadreur/stagiaires', g.id]">Voir la fiche</a></h2>
          <app-livrables role="encadreur" [livrables]="g.livrables" (change)="charger()"></app-livrables>
        </section>
      </ng-container>
    </div>
  `,
})
export class EncadreurLivrablesComponent implements OnInit {
  private suivi = inject(SuiviService);
  livrables = signal<Livrable[]>([]);
  chargement = signal(true);
  filtre = signal<'attente' | 'tous'>('attente');
  statuts = STATUTS_LIVRABLE;

  enAttente = computed(() => this.livrables().filter((l) => l.statut === 'depose'));
  groupes = computed(() => {
    const ids = new Set((this.filtre() === 'attente' ? this.enAttente() : this.livrables()).map((l) => l.stagiaireId));
    return [...ids].map((id) => {
      const l = this.livrables().filter((x) => x.stagiaireId === id);
      return { id, nom: l[0]?.stagiaireNom ?? '', livrables: l };
    });
  });

  async ngOnInit(): Promise<void> { await this.charger(); }
  async charger(): Promise<void> {
    try { this.livrables.set(await this.suivi.livrablesEncadreur()); } finally { this.chargement.set(false); }
  }
}

/** Évaluations saisies par l'encadreur + création pour un stagiaire. */
@Component({
  selector: 'app-encadreur-evaluations',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, EvaluationsComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Évaluations</h1><p class="page-sub">Historique des évaluations de vos stagiaires et fiches PDF.</p></div>
        <div class="page-actions">
          <select [(ngModel)]="cible" aria-label="Stagiaire à évaluer"><option [ngValue]="0">Choisir un stagiaire…</option><option *ngFor="let s of data.stagiaires()" [ngValue]="s.id">{{ s.prenom }} {{ s.nom }}</option></select>
        </div>
      </div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <ng-container *ngIf="!chargement()">
        <app-evaluations *ngIf="cible" role="encadreur" [stagiaireId]="cible" [stagiaireNom]="nom(cible)" [evaluations]="deCible()" (change)="charger()"></app-evaluations>
        <app-evaluations *ngIf="!cible" role="encadreur" [afficherStagiaire]="true" [evaluations]="evaluations()" (change)="charger()"></app-evaluations>
      </ng-container>
    </div>
  `,
})
export class EncadreurEvaluationsComponent implements OnInit {
  data = inject(DataService);
  private suivi = inject(SuiviService);
  evaluations = signal<Evaluation[]>([]);
  chargement = signal(true);
  cible = 0;

  async ngOnInit(): Promise<void> { await this.charger(); }
  async charger(): Promise<void> {
    try { this.evaluations.set(await this.suivi.evaluationsEncadreur()); } finally { this.chargement.set(false); }
  }
  deCible(): Evaluation[] { return this.evaluations().filter((e) => e.stagiaireId === this.cible); }
  nom(id: number): string { const s = this.data.getStagiaire(id); return s ? `${s.prenom} ${s.nom}` : ''; }
}

/** Calendrier des réunions de l'encadreur. */
@Component({
  selector: 'app-encadreur-reunions',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, ReunionsComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header"><div><h1>Réunions</h1><p class="page-sub">Planifiez vos points de suivi : chaque stagiaire est notifié à chaque changement.</p></div></div>
      <app-reunions *ngIf="pret()" [stagiaires]="data.stagiaires()" [echeances]="taches()"></app-reunions>
    </div>
  `,
})
export class EncadreurReunionsComponent implements OnInit {
  data = inject(DataService);
  private suivi = inject(SuiviService);
  taches = signal<Tache[]>([]);
  pret = signal(false);
  async ngOnInit(): Promise<void> {
    await this.data.ready();
    try { this.taches.set(await this.suivi.tachesEncadreur()); } catch { /* calendrier sans échéances */ }
    this.pret.set(true);
  }
}

/** Sujets : ceux de mes stagiaires (avancement) et mes propositions soumises à l'administrateur. */
@Component({
  selector: 'app-encadreur-sujets',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, ModalComponent, ProgressRingComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Sujets de stage</h1><p class="page-sub">L'affectation définitive des sujets reste sous le contrôle de l'administrateur.</p></div>
        <div class="page-actions"><button type="button" class="btn" (click)="nouveau()"><app-icon name="lightbulb"></app-icon> Proposer un sujet</button></div>
      </div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>

      <ng-container *ngIf="!chargement()">
        <h2 class="section-title"><app-icon name="users"></app-icon> Sujets de mes stagiaires</h2>
        <div class="subject-grid">
          <article class="subject-card" *ngFor="let s of attribues()">
            <header><app-progress-ring [valeur]="s.progression?.pourcentage ?? 0" [vide]="!!s.progression?.aucuneTache" [taille]="54"></app-progress-ring>
              <div><h3>{{ s.titre }}</h3><a class="small" [routerLink]="['/encadreur/stagiaires', s.stagiaireId]" [queryParams]="{ onglet: 'sujet' }"><app-icon name="user"></app-icon> {{ s.stagiaireNom }}</a></div></header>
            <p class="clamp-3">{{ s.description }}</p>
            <div class="chips" *ngIf="s.competencesRequises?.length"><span class="chip" *ngFor="let c of s.competencesRequises">{{ c }}</span></div>
            <footer><span class="muted small"><app-icon name="signpost"></app-icon> {{ s.etapes?.length || 0 }} étape(s)</span>
              <a class="btn-secondary btn-sm" [routerLink]="['/encadreur/stagiaires', s.stagiaireId]" [queryParams]="{ onglet: 'sujet' }">Étapes & pédagogie</a></footer>
          </article>
          <div class="empty-state card" *ngIf="!attribues().length"><app-icon name="book"></app-icon>Aucun sujet attribué à vos stagiaires.</div>
        </div>

        <h2 class="section-title"><app-icon name="lightbulb"></app-icon> Mes propositions</h2>
        <div class="table-wrap card" *ngIf="propositions().length; else aucuneProp">
          <table class="table">
            <thead><tr><th>Sujet</th><th>Filière</th><th>Statut</th><th class="col-actions">Actions</th></tr></thead>
            <tbody>
              <tr *ngFor="let s of propositions()">
                <td><b>{{ s.titre }}</b><br><small class="muted clamp-1">{{ s.description }}</small>
                  <div class="small text-danger" *ngIf="s.statutValidation === 'refuse' && s.motifRefus">Motif du refus : {{ s.motifRefus }}</div></td>
                <td>{{ s.filiereNom || 'Toutes les filières' }}</td>
                <td><span class="badge" [ngClass]="s.statutValidation === 'approuve' ? 'badge-success' : s.statutValidation === 'refuse' ? 'badge-danger' : 'badge-warning'">
                  {{ s.statutValidation === 'approuve' ? 'Approuvé' : s.statutValidation === 'refuse' ? 'Refusé' : 'En attente de validation' }}</span></td>
                <td class="col-actions"><div class="table-actions" *ngIf="s.statutValidation !== 'approuve'">
                  <button type="button" class="btn-icon" (click)="editer(s)" aria-label="Modifier"><app-icon name="pencil"></app-icon></button>
                  <button type="button" class="btn-icon danger" (click)="supprimer(s)" aria-label="Supprimer"><app-icon name="trash-2"></app-icon></button></div></td>
              </tr>
            </tbody>
          </table>
        </div>
        <ng-template #aucuneProp><div class="empty-state card"><app-icon name="lightbulb"></app-icon>Vous n'avez proposé aucun sujet.</div></ng-template>
      </ng-container>

      <app-modal *ngIf="form()" [titre]="edition ? 'Modifier la proposition' : 'Proposer un sujet'" sousTitre="Le sujet sera visible après validation par l'administrateur." [large]="true" (fermer)="form.set(false)">
        <form class="form" id="form-sujet" (ngSubmit)="enregistrer()">
          <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
          <div class="field"><label for="s-titre">Titre <span class="req">*</span></label><input id="s-titre" name="titre" [(ngModel)]="m.titre" maxlength="200" required></div>
          <div class="field"><label for="s-desc">Description <span class="req">*</span></label><textarea id="s-desc" name="description" rows="4" [(ngModel)]="m.description" maxlength="5000" required></textarea></div>
          <div class="form-grid">
            <div class="field"><label for="s-fil">Filière</label><select id="s-fil" name="filiere" [(ngModel)]="m.filiereId"><option [ngValue]="null">Toutes les filières</option><option *ngFor="let f of data.filieres()" [ngValue]="f.id">{{ f.nom }} — {{ f.niveau }}</option></select></div>
            <div class="field"><label for="s-comp">Compétences requises <span class="opt">(séparées par des virgules)</span></label><input id="s-comp" name="comp" [(ngModel)]="m.competences" placeholder="Angular, PHP, MySQL"></div>
          </div>
          <div class="field"><label for="s-obj">Objectifs</label><textarea id="s-obj" name="objectifs" rows="3" [(ngModel)]="m.objectifs" maxlength="5000"></textarea></div>
        </form>
        <ng-container pied>
          <button type="button" class="btn-secondary" (click)="form.set(false)">Annuler</button>
          <button type="submit" form="form-sujet" class="btn" [disabled]="occupe() || !m.titre.trim() || !m.description.trim()"><app-icon name="send"></app-icon> {{ edition ? 'Enregistrer et resoumettre' : 'Soumettre la proposition' }}</button>
        </ng-container>
      </app-modal>
    </div>
  `,
})
export class EncadreurSujetsComponent implements OnInit {
  data = inject(DataService);
  private auth = inject(AuthService);
  private suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  sujets = signal<Sujet[]>([]);
  chargement = signal(true);
  form = signal(false);
  occupe = signal(false);
  erreur = signal('');
  edition: Sujet | null = null;
  m = { titre: '', description: '', objectifs: '', competences: '', filiereId: null as number | null };
  relatif = relatif;

  attribues = computed(() => this.sujets().filter((s) => s.stagiaireId !== null));
  propositions = computed(() => this.sujets().filter((s) => s.proposePar === this.auth.currentEncadreurId()));

  async ngOnInit(): Promise<void> { await this.charger(); }
  async charger(): Promise<void> {
    try { this.sujets.set(await this.suivi.sujetsEncadreur()); } finally { this.chargement.set(false); }
  }

  nouveau(): void {
    this.edition = null;
    this.m = { titre: '', description: '', objectifs: '', competences: '', filiereId: null };
    this.erreur.set('');
    this.form.set(true);
  }

  editer(s: Sujet): void {
    this.edition = s;
    this.m = { titre: s.titre, description: s.description, objectifs: s.objectifs ?? '', competences: (s.competencesRequises ?? []).join(', '), filiereId: s.filiereId };
    this.erreur.set('');
    this.form.set(true);
  }

  async enregistrer(): Promise<void> {
    this.occupe.set(true);
    const corps = { titre: this.m.titre, description: this.m.description, objectifs: this.m.objectifs || null, filiereId: this.m.filiereId, competencesRequises: this.m.competences.split(',').map((c) => c.trim()).filter(Boolean) };
    try {
      if (this.edition) {
        await this.suivi.modifierSujet(this.edition.id, corps);
        this.ns.succes('Proposition modifiée', "Elle est de nouveau soumise à l'administrateur.");
      } else {
        const r = await this.suivi.proposerSujet(corps);
        this.ns.succes('Sujet proposé', r.message);
      }
      this.form.set(false);
      await this.charger();
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async supprimer(s: Sujet): Promise<void> {
    if (!(await this.ns.confirmer('Supprimer cette proposition ?', `« ${s.titre} »`, { confirmer: 'Supprimer', danger: true }))) return;
    try {
      await this.suivi.supprimerSujet(s.id);
      this.ns.succes('Proposition supprimée');
      await this.charger();
    } catch (e) {
      this.ns.erreur('Suppression impossible', ApiService.message(e));
    }
  }
}
