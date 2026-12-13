import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ChartConfiguration } from 'chart.js/auto';
import { DashboardEncadreur } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { SuiviService } from '../services/suivi.service';
import { ActivitesComponent } from '../shared/activites.component';
import { ChartComponent, COULEURS } from '../shared/chart.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { STATUTS_STAGE, STATUTS_TACHE, dateCourte, dateHeure, joursRestants, relatif } from '../shared/libelles';
import { IconComponent } from '../ui/icon.component';
import { SkeletonComponent } from '../ui/skeleton.component';
import { EmptyStateComponent } from '../ui/empty-state.component';

@Component({
  selector: 'app-encadreur-dashboard',
  standalone: true,
  imports: [IconComponent, SkeletonComponent, EmptyStateComponent, CommonModule, RouterLink, ChartComponent, ProgressRingComponent, ActivitesComponent],
  template: `
    <div class="page page-wide">
      <section class="hero" *ngIf="d() as d; else chargementTpl">
        <div>
          <p class="hero-kicker">{{ salut() }}, {{ d.encadreur.prenom }}</p>
          <h1>Votre tableau de bord d'encadrement</h1>
          <p class="hero-sub">{{ d.indicateurs.stagiaires }} stagiaire(s) suivi(s) · {{ d.indicateurs.tachesAValider }} tâche(s) et {{ d.indicateurs.livrablesEnAttente }} livrable(s) en attente de votre validation.</p>
          <div class="hero-actions">
            <a class="btn-light" routerLink="/encadreur/taches"><app-icon name="list-checks"></app-icon> Valider les tâches</a>
            <a class="btn-secondary btn-on-dark" routerLink="/encadreur/reunions"><app-icon name="calendar-plus"></app-icon> Planifier une réunion</a>
          </div>
        </div>
        <div class="hero-ring">
          <app-progress-ring [valeur]="d.indicateurs.progressionMoyenne ?? 0" [vide]="d.indicateurs.progressionMoyenne === null" [taille]="118" libelle="Progression moyenne"></app-progress-ring>
          <small>Progression moyenne</small>
        </div>
      </section>

      <ng-container *ngIf="d() as d">
        <div class="stat-grid stat-grid-4">
          <a class="stat" routerLink="/encadreur/stagiaires"><span class="stat-icon"><app-icon name="graduation-cap"></app-icon></span><div><div class="stat-label">Stagiaires encadrés</div><div class="stat-value">{{ d.indicateurs.stagiaires }}</div><div class="stat-sub">{{ d.indicateurs.stagesEnCours }} en cours · {{ d.indicateurs.stagesTermines }} terminé(s)</div></div></a>
          <a class="stat" routerLink="/encadreur/livrables"><span class="stat-icon warning"><app-icon name="folder-check"></app-icon></span><div><div class="stat-label">Livrables reçus</div><div class="stat-value">{{ d.indicateurs.livrablesRecus }}</div><div class="stat-sub">{{ d.indicateurs.livrablesEnAttente }} en attente de validation</div></div></a>
          <a class="stat" routerLink="/encadreur/taches"><span class="stat-icon success"><app-icon name="circle-check-big"></app-icon></span><div><div class="stat-label">Tâches terminées</div><div class="stat-value">{{ d.indicateurs.tachesTerminees }}<small> / {{ d.indicateurs.tachesTotal }}</small></div><div class="stat-sub">{{ d.indicateurs.tachesAValider }} à valider</div></div></a>
          <a class="stat" routerLink="/encadreur/taches"><span class="stat-icon danger"><app-icon name="alarm-clock"></app-icon></span><div><div class="stat-label">Tâches en retard</div><div class="stat-value">{{ d.indicateurs.tachesEnRetard }}</div><div class="stat-sub">échéance dépassée</div></div></a>
        </div>

        <div class="section-head mt">
          <h2 class="section-title" style="margin:0"><app-icon name="graduation-cap"></app-icon> Mes stagiaires</h2>
          <a class="btn-secondary btn-sm" routerLink="/encadreur/stagiaires">Voir la liste complète <app-icon name="arrow-right"></app-icon></a>
        </div>
        <div class="people-cards mb" *ngIf="d.stagiaires.length; else aucunStagiaire">
          <a class="person-card" *ngFor="let s of d.stagiaires" [routerLink]="['/encadreur/stagiaires', s.id]">
            <div class="pc-top">
              <span class="avatar avatar-lg">{{ initiales(s.nom) }}</span>
              <span class="badge" [ngClass]="stages[s.statutStage].badge">{{ stages[s.statutStage].libelle }}</span>
            </div>
            <b>{{ s.nom }}</b>
            <small class="muted">{{ s.filiere }}</small>
            <p class="pc-sujet" [class.muted]="!s.sujet"><app-icon name="book-open"></app-icon>{{ s.sujet || 'Sujet non attribué' }}</p>
            <div class="pc-progress">
              <span>Progression</span>
              <div class="progress" role="progressbar" [attr.aria-valuenow]="s.progression.pourcentage" aria-valuemin="0" aria-valuemax="100" [attr.aria-label]="'Progression de ' + s.nom"><span [style.width.%]="s.progression.aucuneTache ? 0 : s.progression.pourcentage"></span></div>
              <b>{{ s.progression.aucuneTache ? '—' : s.progression.pourcentage + '%' }}</b>
            </div>
            <div class="pc-foot">
              <small class="muted">{{ s.derniereActivite ? 'Actif ' + relatif(s.derniereActivite) : 'Aucune activité' }}</small>
              <span class="pc-open">Ouvrir la fiche <app-icon name="arrow-right"></app-icon></span>
            </div>
          </a>
        </div>

        <div class="grid-dash">
          <section class="card span-2">
            <div class="card-header"><h2><app-icon name="chart-column"></app-icon> Progression des stagiaires</h2><span class="card-sub">Part des tâches validées par stagiaire</span></div>
            <div class="card-body chart-box" *ngIf="d.stagiaires.length; else aucunStagiaire"><app-chart [config]="graphProgression()"></app-chart></div>
          </section>
          <section class="card">
            <div class="card-header"><h2><app-icon name="chart-pie"></app-icon> Tâches par statut</h2></div>
            <div class="card-body chart-box" *ngIf="d.indicateurs.tachesTotal; else aucuneTache"><app-chart [config]="graphStatuts()"></app-chart></div>
          </section>
          <section class="card span-2">
            <div class="card-header"><h2><app-icon name="chart-line"></app-icon> Activité des 8 dernières semaines</h2></div>
            <div class="card-body chart-box"><app-chart [config]="graphActivite()"></app-chart></div>
          </section>
          <section class="card">
            <div class="card-header"><h2><app-icon name="calendar-days"></app-icon> Prochaines réunions</h2><a routerLink="/encadreur/reunions">Calendrier</a></div>
            <div class="card-body stack-sm">
              <a class="mini-meeting" *ngFor="let r of d.prochainesReunions" routerLink="/encadreur/reunions">
                <span class="mm-date"><b>{{ jour(r.debut) }}</b><small>{{ mois(r.debut) }}</small></span>
                <span><b>{{ r.titre }}</b><small class="muted">{{ dateHeure(r.debut) }} · {{ r.stagiaireNom }}</small></span>
                <app-icon name="video" class="text-primary" *ngIf="r.lienVisio"></app-icon>
              </a>
              <div class="empty-mini" *ngIf="!d.prochainesReunions.length"><app-icon name="calendar-check"></app-icon><p>Aucune réunion planifiée.</p></div>
            </div>
          </section>
        </div>

        <div class="grid-3 mt">
          <section class="card">
            <div class="card-header"><h2><app-icon name="hourglass"></app-icon> À valider</h2><span class="count">{{ d.tachesAValider.length }}</span></div>
            <div class="card-body list-compact">
              <a class="lc-item" *ngFor="let t of d.tachesAValider" [routerLink]="['/encadreur/stagiaires', t.stagiaireId]" [queryParams]="{ onglet: 'taches' }">
                <span class="lc-ico warning"><app-icon name="list-checks"></app-icon></span>
                <span><b>{{ t.titre }}</b><small class="muted">{{ t.stagiaireNom }} · soumise {{ relatif(t.dateSoumission) }}</small></span>
              </a>
              <a class="lc-item" *ngFor="let l of d.livrablesAExaminer" [routerLink]="['/encadreur/stagiaires', l.stagiaireId]" [queryParams]="{ onglet: 'livrables' }">
                <span class="lc-ico info"><app-icon [name]="l.type === 'projet' ? 'file-archive' : 'file-text'"></app-icon></span>
                <span><b>{{ l.type === 'projet' ? 'Projet' : 'Rapport' }} v{{ l.version }}</b><small class="muted">{{ l.stagiaireNom }} · déposé {{ relatif(l.deposeLe) }}</small></span>
              </a>
              <div class="empty-mini" *ngIf="!d.tachesAValider.length && !d.livrablesAExaminer.length"><app-icon name="inbox"></app-icon><p>Rien à valider pour le moment.</p></div>
            </div>
          </section>
          <section class="card">
            <div class="card-header"><h2><app-icon name="alarm-clock"></app-icon> Échéances (3 semaines)</h2></div>
            <div class="card-body list-compact">
              <div class="lc-item" *ngFor="let t of d.echeances">
                <span class="lc-ico" [ngClass]="t.enRetard ? 'danger' : 'neutral'"><app-icon name="calendar"></app-icon></span>
                <span><b>{{ t.titre }}</b><small class="muted">{{ t.stagiaireNom }} · {{ echeance(t.dateLimite) }}</small></span>
              </div>
              <div class="empty-mini" *ngIf="!d.echeances.length"><app-icon name="calendar-check-2"></app-icon><p>Aucune échéance proche.</p></div>
            </div>
          </section>
          <section class="card">
            <div class="card-header"><h2><app-icon name="activity"></app-icon> Activité récente</h2></div>
            <div class="card-body"><app-activites [activites]="d.activitesRecentes"></app-activites></div>
          </section>
        </div>

      </ng-container>

      <ng-template #chargementTpl>
        <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
        <app-skeleton *ngIf="!erreur()" variant="page"></app-skeleton>
      </ng-template>
      <ng-template #aucunStagiaire><app-empty-state icon="graduation-cap" titre="Aucun stagiaire affecté" texte="L'administrateur vous affectera vos stagiaires : ils apparaîtront ici avec leur progression."></app-empty-state></ng-template>
      <ng-template #aucuneTache><app-empty-state icon="list-todo" titre="Aucune tâche" texte="Créez des tâches pour suivre l'avancement." [compact]="true"></app-empty-state></ng-template>
    </div>
  `,
})
export class EncadreurDashboardComponent implements OnInit {
  private suivi = inject(SuiviService);
  auth = inject(AuthService);
  d = signal<DashboardEncadreur | null>(null);
  erreur = signal('');
  stages = STATUTS_STAGE;
  relatif = relatif;
  dateHeure = dateHeure;

  async ngOnInit(): Promise<void> {
    try {
      this.d.set(await this.suivi.dashboardEncadreur());
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    }
  }

  salut(): string { return new Date().getHours() < 18 ? 'Bonjour' : 'Bonsoir'; }
  initiales(n: string): string { const m = n.split(' '); return ((m[0]?.[0] ?? '') + (m[m.length - 1]?.[0] ?? '')).toUpperCase(); }
  jour(d: string): string { return String(new Date(d.replace(' ', 'T')).getDate()); }
  mois(d: string): string { return new Date(d.replace(' ', 'T')).toLocaleDateString('fr-FR', { month: 'short' }); }
  echeance(d: string | null): string {
    const j = joursRestants(d);
    return j === null ? '' : j < 0 ? `en retard de ${-j} j` : j === 0 ? "aujourd'hui" : `dans ${j} j · ${dateCourte(d)}`;
  }

  graphProgression = computed<ChartConfiguration<'bar'>>(() => {
    const s = this.d()?.stagiaires ?? [];
    return {
      type: 'bar',
      data: {
        labels: s.map((x) => x.nom),
        datasets: [{ label: 'Progression (%)', data: s.map((x) => x.progression.pourcentage), backgroundColor: s.map((x) => (x.progression.enRetard ? COULEURS.ambre : COULEURS.marine)), borderRadius: 6, maxBarThickness: 26 }],
      },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        scales: { x: { min: 0, max: 100, ticks: { callback: (v) => v + ' %' }, grid: { color: 'rgba(100,116,139,.15)' } }, y: { grid: { display: false } } },
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => `${c.parsed.x} % des tâches validées` } } },
      },
    };
  });

  graphStatuts = computed<ChartConfiguration<'doughnut'>>(() => {
    const p = this.d()?.tachesParStatut;
    const couleurs = ['#94a3b8', '#4f46e5', '#f59e0b', '#ef4444', '#10b981'];
    return {
      type: 'doughnut',
      data: { labels: STATUTS_TACHE.map((s) => s.libelle), datasets: [{ data: STATUTS_TACHE.map((s) => p?.[s.cle] ?? 0), backgroundColor: couleurs, borderColor: 'transparent' }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'bottom' } } },
    };
  });

  graphActivite = computed<ChartConfiguration<'line'>>(() => {
    const a = this.d()?.activiteHebdo ?? [];
    const lib = a.map((x) => new Date(x.semaine).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }));
    return {
      type: 'line',
      data: {
        labels: lib,
        datasets: [
          { label: 'Tâches validées', data: a.map((x) => x.tachesValidees), borderColor: COULEURS.vert, backgroundColor: 'rgba(7,148,85,.12)', fill: true, tension: 0.35 },
          { label: 'Tâches soumises', data: a.map((x) => x.tachesSoumises), borderColor: COULEURS.marine, tension: 0.35 },
          { label: 'Livrables déposés', data: a.map((x) => x.livrables), borderColor: COULEURS.ambre, tension: 0.35, borderDash: [5, 4] },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } }, plugins: { legend: { position: 'bottom' } } },
    };
  });
}
