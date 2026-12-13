import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { Activite, Affectation, Evaluation } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { EvaluationsComponent } from '../shared/evaluations.component';
import { correspond, telechargerCsv } from '../shared/format';
import { ModalComponent } from '../shared/modal.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { STATUTS_STAGE, dateCourte, dateHeure, relatif } from '../shared/libelles';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

/** Affectation de plusieurs stagiaires à un encadreur, réaffectation, historique. */
@Component({
  selector: 'app-affectations',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, ModalComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Affectations</h1><p class="page-sub">Un encadreur peut suivre plusieurs stagiaires ; l'historique de chaque affectation est conservé.</p></div>
      </div>

      <div class="grid-main-side">
        <section class="card">
          <div class="card-header"><h2><app-icon name="network"></app-icon> Nouvelle affectation</h2></div>
          <div class="card-body form">
            <div class="field">
              <label for="enc">Encadreur</label>
              <select id="enc" [(ngModel)]="encadreurId" name="enc">
                <option [ngValue]="0" disabled>Choisir un encadreur</option>
                <option *ngFor="let e of encadreursUtilisables()" [ngValue]="e.id">{{ e.prenom }} {{ e.nom }} — {{ e.nbStagiaires }}/{{ e.capaciteMax }} stagiaire(s){{ e.etatCompte === 'en_attente_activation' ? ' · compte à activer' : '' }}</option>
              </select>
            </div>
            <div class="field">
              <div class="label-row"><span class="label">Stagiaires acceptés ({{ selection.size }} sélectionné(s))</span>
                <label class="checkbox small"><input type="checkbox" [(ngModel)]="sansEncadreur" name="sans"> Sans encadreur uniquement</label></div>
              <div class="search"><app-icon name="search"></app-icon><input [(ngModel)]="recherche" name="rech" placeholder="Rechercher un stagiaire" aria-label="Rechercher un stagiaire"></div>
              <div class="pick-list" role="group" aria-label="Stagiaires">
                <label class="pick" *ngFor="let s of candidats()" [class.on]="selection.has(s.id)" [class.dim]="encadreurId && (s.encadreurIds ?? []).includes(encadreurId)">
                  <input type="checkbox" [checked]="selection.has(s.id)" (change)="basculer(s.id)" [disabled]="!!encadreurId && (s.encadreurIds ?? []).includes(encadreurId)">
                  <span class="avatar avatar-sm">{{ s.prenom[0] }}{{ s.nom[0] }}</span>
                  <span class="pick-txt"><b>{{ s.prenom }} {{ s.nom }}</b><small>{{ data.getFiliereNom(s.filiereId) }} · {{ (s.encadreurIds ?? []).length ? 'suivi par ' + nomsEncadreurs(s.encadreurIds ?? []) : 'aucun encadreur' }}</small></span>
                </label>
                <p class="muted small" *ngIf="!candidats().length">Aucun stagiaire accepté ne correspond.</p>
              </div>
            </div>
            <div class="alert alert-warn" *ngIf="depassement()"><app-icon name="triangle-alert"></app-icon> {{ depassement() }}</div>
          </div>
          <div class="card-footer">
            <button type="button" class="btn" (click)="affecter(false)" [disabled]="!encadreurId || !selection.size || occupe()"><app-icon name="check"></app-icon> Affecter {{ selection.size || '' }} stagiaire(s)</button>
          </div>
        </section>

        <aside class="card">
          <div class="card-header"><h3><app-icon name="gauge"></app-icon> Charge des encadreurs</h3></div>
          <div class="card-body stack-sm">
            <div class="charge-row" *ngFor="let e of data.encadreurs()">
              <div class="charge-top"><b>{{ e.prenom }} {{ e.nom }}</b><small>{{ e.nbStagiaires }}/{{ e.capaciteMax }}</small></div>
              <div class="charge"><span [style.width.%]="pct(e.nbStagiaires, e.capaciteMax)" [attr.data-niveau]="pct(e.nbStagiaires, e.capaciteMax) >= 100 ? 'plein' : pct(e.nbStagiaires, e.capaciteMax) >= 75 ? 'haut' : 'ok'"></span></div>
            </div>
          </div>
        </aside>
      </div>

      <section class="card mt">
        <div class="card-header"><h2><app-icon name="history"></app-icon> Affectations</h2>
          <div class="segmented"><button type="button" [class.active]="vue() === 'actives'" (click)="vue.set('actives')">Actives</button><button type="button" [class.active]="vue() === 'toutes'" (click)="vue.set('toutes')">Historique complet</button></div></div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Stagiaire</th><th>Encadreur</th><th>Période</th><th>État</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
              <tr *ngFor="let a of affectationsVisibles()">
                <td><a [routerLink]="['/stagiaires', a.stagiaireId, 'encadreurs']"><b>{{ a.stagiaireNom }}</b></a></td>
                <td>{{ a.encadreurNom }}</td>
                <td class="small">{{ dateCourte(a.dateDebut) }} → {{ a.dateFin ? dateCourte(a.dateFin) : "aujourd'hui" }}<div class="muted" *ngIf="a.motifFin">{{ a.motifFin }}</div></td>
                <td><span class="badge" [ngClass]="a.active ? 'badge-success' : ''">{{ a.active ? 'Active' : 'Terminée' }}</span></td>
                <td class="col-actions"><div class="table-actions" *ngIf="a.active">
                  <button type="button" class="btn-secondary btn-sm" (click)="ouvrirReaffectation(a)"><app-icon name="arrow-left-right"></app-icon> Réaffecter</button>
                  <button type="button" class="btn-icon danger" (click)="terminer(a)" title="Terminer l'affectation" aria-label="Terminer l'affectation"><app-icon name="circle-x"></app-icon></button></div></td>
              </tr>
              <tr *ngIf="!affectationsVisibles().length"><td colspan="5" class="empty-state"><app-icon name="network"></app-icon> Aucune affectation.</td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <app-modal *ngIf="reaff() as a" titre="Réaffecter le stagiaire" [sousTitre]="a.stagiaireNom + ' — actuellement suivi par ' + a.encadreurNom" (fermer)="reaff.set(null)">
        <div class="form">
          <div class="field"><label for="nouv">Nouvel encadreur</label>
            <select id="nouv" [(ngModel)]="nouvelEncadreur" name="nouv"><option [ngValue]="0" disabled>Choisir</option>
              <option *ngFor="let e of encadreursUtilisables()" [ngValue]="e.id" [disabled]="e.id === a.encadreurId">{{ e.prenom }} {{ e.nom }} ({{ e.nbStagiaires }}/{{ e.capaciteMax }})</option></select></div>
          <div class="field"><label for="motif">Motif <span class="opt">(facultatif)</span></label><input id="motif" [(ngModel)]="motif" name="motif" maxlength="255" placeholder="Équilibrage de la charge, changement de sujet…"></div>
          <p class="field-hint">L'ancien encadreur perd immédiatement l'accès aux données du stagiaire ; l'historique est conservé.</p>
        </div>
        <ng-container pied>
          <button type="button" class="btn-secondary" (click)="reaff.set(null)">Annuler</button>
          <button type="button" class="btn" (click)="reaffecter(a)" [disabled]="!nouvelEncadreur || occupe()">Réaffecter</button>
        </ng-container>
      </app-modal>
    </div>
  `,
})
export class AffectationsComponent implements OnInit {
  data = inject(DataService);
  private ns = inject(NotificationService);
  encadreurId = 0;
  recherche = '';
  sansEncadreur = false;
  selection = new Set<number>();
  occupe = signal(false);
  affectations = signal<Affectation[]>([]);
  vue = signal<'actives' | 'toutes'>('actives');
  reaff = signal<Affectation | null>(null);
  nouvelEncadreur = 0;
  motif = '';
  dateCourte = dateCourte;

  encadreursUtilisables = computed(() => this.data.encadreurs().filter((e) => e.etatCompte !== 'desactive'));
  affectationsVisibles = computed(() => this.affectations().filter((a) => this.vue() === 'toutes' || a.active));

  async ngOnInit(): Promise<void> {
    await this.data.ready();
    await this.chargerHistorique();
  }

  async chargerHistorique(): Promise<void> {
    try { this.affectations.set(await this.data.affectations()); } catch { /* tableau vide */ }
  }

  candidats() {
    return this.data.stagiaires()
      .filter((s) => s.statut === 'accepte')
      .filter((s) => !this.sansEncadreur || !(s.encadreurIds ?? []).length)
      .filter((s) => correspond(this.recherche, s.nom, s.prenom, s.email));
  }

  nomsEncadreurs(ids: number[]): string {
    return ids.map((id) => { const e = this.data.getEncadreur(id); return e ? `${e.prenom} ${e.nom}` : ''; }).join(', ');
  }

  pct(n?: number, c?: number): number { return Math.min(100, Math.round(((n ?? 0) / Math.max(1, c ?? 1)) * 100)); }

  basculer(id: number): void {
    this.selection.has(id) ? this.selection.delete(id) : this.selection.add(id);
  }

  depassement(): string {
    const e = this.data.getEncadreur(this.encadreurId);
    if (!e) return '';
    const apres = (e.nbStagiaires ?? 0) + [...this.selection].filter((id) => !(e.stagiaireIds ?? []).includes(id)).length;
    return apres > (e.capaciteMax ?? 99) ? `${e.prenom} ${e.nom} suivrait ${apres} stagiaires pour une capacité de ${e.capaciteMax}.` : '';
  }

  async affecter(forcer: boolean): Promise<void> {
    this.occupe.set(true);
    try {
      await this.data.affecter(this.encadreurId, [...this.selection], forcer);
      this.ns.succes('Affectation enregistrée', "L'encadreur et les stagiaires ont été notifiés.");
      this.selection.clear();
      await this.chargerHistorique();
    } catch (e) {
      if (e instanceof HttpErrorResponse && e.status === 409 && !forcer && /Capacité/.test(ApiService.message(e))) {
        if (await this.ns.confirmer('Capacité dépassée', ApiService.message(e), { confirmer: 'Affecter quand même' })) {
          this.occupe.set(false);
          return this.affecter(true);
        }
      } else {
        this.ns.erreur('Affectation impossible', ApiService.message(e));
      }
    } finally {
      this.occupe.set(false);
    }
  }

  ouvrirReaffectation(a: Affectation): void {
    this.nouvelEncadreur = 0;
    this.motif = '';
    this.reaff.set(a);
  }

  async reaffecter(a: Affectation): Promise<void> {
    this.occupe.set(true);
    try {
      await this.data.reaffecter(a.stagiaireId, a.encadreurId, this.nouvelEncadreur, this.motif);
      this.ns.succes('Stagiaire réaffecté');
      this.reaff.set(null);
      await this.chargerHistorique();
    } catch (e) {
      this.ns.erreur('Réaffectation impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async terminer(a: Affectation): Promise<void> {
    if (!(await this.ns.confirmer("Terminer l'affectation ?", `${a.encadreurNom} ne suivra plus ${a.stagiaireNom}. L'historique est conservé.`, { confirmer: 'Terminer', danger: true }))) return;
    try {
      await this.data.terminerAffectation(a.id, "Fin d'affectation");
      this.ns.succes('Affectation terminée');
      await this.chargerHistorique();
    } catch (e) {
      this.ns.erreur('Action impossible', ApiService.message(e));
    }
  }
}

/** Supervision de l'avancement de tous les stages. */
@Component({
  selector: 'app-supervision',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, ProgressRingComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Suivi des stages</h1><p class="page-sub">Avancement calculé à partir des tâches validées par les encadreurs.</p></div>
        <div class="page-actions"><button type="button" class="btn-secondary" (click)="exporter()" [disabled]="!lignes().length"><app-icon name="download"></app-icon> Exporter (CSV)</button></div>
      </div>
      <section class="card">
        <div class="toolbar">
          <div class="search"><app-icon name="search"></app-icon><input [(ngModel)]="recherche" placeholder="Stagiaire, encadreur…" aria-label="Rechercher"></div>
          <div class="toolbar-filters">
            <select [(ngModel)]="statut" aria-label="Statut du stage"><option value="">Tous les statuts</option><option *ngFor="let s of statuts" [value]="s.cle">{{ s.libelle }}</option></select>
            <label class="checkbox small"><input type="checkbox" [(ngModel)]="retardSeul"> En retard uniquement</label>
          </div>
        </div>
        <app-skeleton *ngIf="chargement()" variant="table" [count]="4"></app-skeleton>
        <div class="table-wrap" *ngIf="!chargement()">
          <table class="table">
            <thead><tr><th>Stagiaire</th><th>Encadreur(s)</th><th>Période</th><th>Statut</th><th>Avancement</th><th>Livrables validés</th><th>Dernière note</th></tr></thead>
            <tbody>
              <tr *ngFor="let s of filtres()">
                <td><a [routerLink]="['/stagiaires', s.id, 'encadreurs']"><b>{{ s.prenom }} {{ s.nom }}</b></a><br><small class="muted">{{ s.filiereNom }}</small></td>
                <td class="small">{{ noms(s) || '—' }}</td>
                <td class="small nowrap">{{ dateCourte(s.dateDebutStage) }}<br>{{ dateCourte(s.dateFinStage) }}</td>
                <td><span class="badge" [ngClass]="stages[s.statutStage || 'non_demarre'].badge">{{ stages[s.statutStage || 'non_demarre'].libelle }}</span></td>
                <td><div class="progress-cell"><app-progress-ring [valeur]="s.progression?.pourcentage ?? 0" [vide]="!!s.progression?.aucuneTache" [taille]="40"></app-progress-ring>
                  <small class="muted">{{ s.progression?.terminees }}/{{ s.progression?.total }}<span class="text-danger" *ngIf="s.progression?.enRetard"> · {{ s.progression?.enRetard }} en retard</span></small></div></td>
                <td>{{ s.livrablesValides }} / 2</td>
                <td>{{ s.derniereNote !== null ? (s.derniereNote | number: '1.0-2' : 'fr-FR') + '/20' : '—' }}</td>
              </tr>
              <tr *ngIf="!filtres().length"><td colspan="7" class="empty-state"><app-icon name="activity"></app-icon> Aucun stage ne correspond.</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  `,
})
export class SupervisionComponent implements OnInit {
  private suivi = inject(SuiviService);
  lignes = signal<Awaited<ReturnType<SuiviService['supervision']>>>([]);
  chargement = signal(true);
  recherche = '';
  statut = '';
  retardSeul = false;
  stages = STATUTS_STAGE;
  statuts = Object.entries(STATUTS_STAGE).map(([cle, v]) => ({ cle, libelle: v.libelle }));
  dateCourte = dateCourte;

  async ngOnInit(): Promise<void> {
    try { this.lignes.set(await this.suivi.supervision()); } finally { this.chargement.set(false); }
  }

  noms(s: { encadreurs: { nom: string }[] }): string { return s.encadreurs.map((e) => e.nom).join(', '); }

  filtres() {
    return this.lignes().filter((s) => correspond(this.recherche, s.nom, s.prenom, this.noms(s))
      && (!this.statut || s.statutStage === this.statut) && (!this.retardSeul || (s.progression?.enRetard ?? 0) > 0));
  }

  exporter(): void {
    telechargerCsv('suivi-des-stages.csv', [
      ['Prénom', 'Nom', 'Filière', 'Encadreur(s)', 'Début', 'Fin', 'Statut', 'Avancement (%)', 'Tâches validées', 'Tâches', 'En retard', 'Livrables validés', 'Dernière note'],
      ...this.filtres().map((s) => [s.prenom, s.nom, s.filiereNom ?? '', this.noms(s), s.dateDebutStage ?? '', s.dateFinStage ?? '', this.stages[s.statutStage ?? 'non_demarre'].libelle,
        String(s.progression?.pourcentage ?? 0), String(s.progression?.terminees ?? 0), String(s.progression?.total ?? 0), String(s.progression?.enRetard ?? 0), String(s.livrablesValides), s.derniereNote !== null ? String(s.derniereNote) : '']),
    ]);
  }
}

/** Consultation de toutes les évaluations (administrateur). */
@Component({
  selector: 'app-evaluations-admin',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, EvaluationsComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Évaluations</h1><p class="page-sub">{{ evaluations().length }} évaluation(s) · moyenne {{ moyenne() !== null ? (moyenne() | number: '1.0-2' : 'fr-FR') + '/20' : '—' }}</p></div>
        <div class="page-actions">
          <select [(ngModel)]="filtre" aria-label="Filtrer"><option value="">Toutes</option><option value="publiee">Publiées</option><option value="brouillon">Brouillons</option><option value="finale">Finales</option></select>
          <button type="button" class="btn-secondary" (click)="exporter()" [disabled]="!evaluations().length"><app-icon name="download"></app-icon> CSV</button>
        </div>
      </div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <app-evaluations *ngIf="!chargement()" role="admin" [afficherStagiaire]="true" [evaluations]="filtrees()"></app-evaluations>
    </div>
  `,
})
export class EvaluationsAdminComponent implements OnInit {
  private suivi = inject(SuiviService);
  evaluations = signal<Evaluation[]>([]);
  chargement = signal(true);
  filtre = '';
  moyenne = computed(() => {
    const l = this.evaluations();
    return l.length ? l.reduce((a, e) => a + e.noteGlobale, 0) / l.length : null;
  });

  async ngOnInit(): Promise<void> {
    try { this.evaluations.set(await this.suivi.toutesEvaluations()); } finally { this.chargement.set(false); }
  }

  filtrees(): Evaluation[] {
    return this.evaluations().filter((e) => !this.filtre || (this.filtre === 'publiee' && e.publiee) || (this.filtre === 'brouillon' && !e.publiee) || (this.filtre === 'finale' && e.type === 'finale'));
  }

  exporter(): void {
    telechargerCsv('evaluations.csv', [
      ['Stagiaire', 'Encadreur', 'Type', 'Date', 'Publiée', 'Note globale', 'Qualité technique', 'Délais', 'Autonomie', 'Communication', 'Assiduité', 'Rapport', 'Projet', 'Objectifs'],
      ...this.filtrees().map((e) => [e.stagiaireNom ?? '', e.encadreurNom ?? '', e.type, e.creeLe, e.publiee ? 'Oui' : 'Non', String(e.noteGlobale),
        ...[e.criteres.qualiteTechnique, e.criteres.respectDelais, e.criteres.autonomie, e.criteres.communication, e.criteres.assiduite, e.criteres.qualiteRapport, e.criteres.qualiteProjet, e.criteres.atteinteObjectifs].map(String)]),
    ]);
  }
}

/** Journal des actions importantes (audit). */
@Component({
  selector: 'app-journal',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div><h1>Journal d'activité</h1><p class="page-sub">Traçabilité des opérations importantes et sensibles (connexions, droits, tentatives d'accès refusées…).</p></div>
      </div>
      <section class="card">
        <div class="toolbar">
          <div class="toolbar-filters">
            <select [(ngModel)]="action" (ngModelChange)="charger()" aria-label="Action"><option value="">Toutes les actions</option><option *ngFor="let a of actions()" [value]="a">{{ a }}</option></select>
            <select [(ngModel)]="role" (ngModelChange)="charger()" aria-label="Acteur"><option value="">Tous les acteurs</option><option value="admin">Administrateur</option><option value="encadreur">Encadreurs</option><option value="stagiaire">Stagiaires</option><option value="systeme">Système</option></select>
            <label class="checkbox small"><input type="checkbox" [(ngModel)]="sensibles" (ngModelChange)="charger()"> Opérations sensibles uniquement</label>
          </div>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Date</th><th>Acteur</th><th>Action</th><th>Description</th><th>Adresse IP</th></tr></thead>
            <tbody>
              <tr *ngFor="let e of entrees()" [class.row-alert]="e.action === 'acces_refuse'">
                <td class="nowrap small">{{ dateHeure(e.date) }}<br><span class="muted">{{ relatif(e.date) }}</span></td>
                <td><b>{{ e.acteurNom || '—' }}</b><br><small class="muted">{{ e.acteurRole }}</small></td>
                <td><code>{{ e.action }}</code> <app-icon name="shield-alert" class="text-danger" *ngIf="e.sensible" title="Opération sensible"></app-icon></td>
                <td>{{ e.description }}</td>
                <td class="small muted">{{ e.ip || '—' }}</td>
              </tr>
              <tr *ngIf="!entrees().length"><td colspan="5" class="empty-state"><app-icon name="book"></app-icon> Aucune entrée.</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  `,
})
export class JournalComponent implements OnInit {
  private suivi = inject(SuiviService);
  entrees = signal<Activite[]>([]);
  actions = signal<string[]>([]);
  action = '';
  role = '';
  sensibles = false;
  dateHeure = dateHeure;
  relatif = relatif;

  async ngOnInit(): Promise<void> { await this.charger(); }

  async charger(): Promise<void> {
    try {
      const r = await this.suivi.journal({ action: this.action, role: this.role, sensibles: this.sensibles ? '1' : '' });
      this.entrees.set(r.entrees);
      this.actions.set(r.actions);
    } catch { /* tableau vide */ }
  }
}
