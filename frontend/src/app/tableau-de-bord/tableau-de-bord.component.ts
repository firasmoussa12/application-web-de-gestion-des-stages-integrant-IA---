import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ChartConfiguration } from 'chart.js/auto';
import { DataService } from '../services/data.service';
import { TableauAnalyses } from '../models/recommandation.model';
import { DashboardAdmin } from '../models/suivi.model';
import { SuiviService } from '../services/suivi.service';
import { ActivitesComponent } from '../shared/activites.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { ChartComponent, COULEURS, PALETTE } from '../shared/chart.component';
import { initiales, libelleStatut, niveauScore } from '../shared/format';
import { IconComponent } from '../ui/icon.component';
import { SkeletonComponent } from '../ui/skeleton.component';
import { EmptyStateComponent } from '../ui/empty-state.component';
import { AuthService } from '../services/auth.service';

@Component({
  selector: 'app-tableau-de-bord',
  standalone: true,
  imports: [IconComponent, SkeletonComponent, EmptyStateComponent, CommonModule, RouterLink, ChartComponent, ActivitesComponent, ProgressRingComponent],
  templateUrl: './tableau-de-bord.component.html',
  styleUrl: './tableau-de-bord.component.css',
})
export class TableauDeBordComponent implements OnInit {
  data = inject(DataService);
  initiales = initiales;
  libelleStatut = libelleStatut;
  niveauScore = niveauScore;
  aujourdHui = new Date();
  auth = inject(AuthService);
  salutation = new Date().getHours() >= 18 ? 'Bonsoir' : 'Bonjour';
  chargementStats = signal(true);

  // ---------- Analyses des CV par Gemini (facultatives : le tableau de bord reste utilisable sans) ----------
  ia = signal<TableauAnalyses | null>(null);

  // ---------- Suivi des stages, encadreurs et évaluations (API /admin/dashboard) ----------
  private suivi = inject(SuiviService);
  stats = signal<DashboardAdmin | null>(null);

  async ngOnInit(): Promise<void> {
    this.suivi.dashboardAdmin().then((d) => this.stats.set(d)).catch(() => this.stats.set(null)).finally(() => this.chargementStats.set(false));
    try {
      this.ia.set(await this.data.tableauAnalyses());
    } catch {
      this.ia.set(null);
    }
  }

  chargeEncadreurs = computed<ChartConfiguration<'bar'>>(() => {
    const c = this.stats()?.chargeEncadreurs ?? [];
    return {
      type: 'bar',
      data: {
        labels: c.map((e) => e.nom),
        datasets: [
          { label: 'Stagiaires suivis', data: c.map((e) => e.stagiaires), backgroundColor: c.map((e) => (e.stagiaires > e.capacite ? COULEURS.rouge : COULEURS.marine)), borderRadius: 4, maxBarThickness: 26 },
          { label: 'Capacité', data: c.map((e) => e.capacite), backgroundColor: 'rgba(148,163,184,.35)', borderRadius: 4, maxBarThickness: 26 },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } }, plugins: { legend: { position: 'bottom' } } },
    };
  });

  distributionNotes = computed<ChartConfiguration<'bar'>>(() => {
    const d = this.stats()?.evaluations.distribution ?? {};
    return {
      type: 'bar',
      data: { labels: Object.keys(d).map((k) => k + ' /20'), datasets: [{ label: 'Évaluations', data: Object.values(d), backgroundColor: ['#ef4444', '#f59e0b', '#fbbf24', '#4f46e5', '#14b8a6', '#10b981'], borderRadius: 6, maxBarThickness: 34 }] },
      options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } }, plugins: { legend: { display: false } } },
    };
  });

  statutsStages = computed<ChartConfiguration<'doughnut'>>(() => {
    const s = this.stats()?.stagiaires ?? {};
    return {
      type: 'doughnut',
      data: { labels: ['En cours', 'Terminés', 'Non démarrés', 'Suspendus'], datasets: [{ data: [s['en_cours'] ?? 0, s['termines'] ?? 0, s['non_demarres'] ?? 0, s['suspendus'] ?? 0], backgroundColor: ['#4f46e5', '#10b981', '#94a3b8', '#f59e0b'], borderColor: 'transparent' }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: '66%', plugins: { legend: { position: 'bottom' } } },
    };
  });

  dernieresAnalyses = computed(() => (this.ia()?.analyses ?? []).slice(0, 4));
  nbCv = computed(() => this.data.stagiaires().filter((s) => !!s.cv).length);

  // ---------- Indicateurs ----------
  total = computed(() => this.data.stagiaires().length);
  acceptes = computed(() => this.data.stagiaires().filter((s) => s.statut === 'accepte'));
  enAttente = computed(() => this.data.stagiaires().filter((s) => s.statut === 'en_attente').length);
  sujetsDisponibles = computed(() => this.data.getSujetsDisponibles().length);
  encadreursDisponibles = computed(() => this.data.getEncadreursDisponibles().length);

  // Stagiaires acceptés à qui il manque un sujet ou un encadreur
  aCompleter = computed(() =>
    this.acceptes()
      .map((s) => ({
        s,
        sansSujet: this.data.getSujetsByStagiaire(s.id).length === 0,
        sansEncadreur: this.data.getEncadreursByStagiaire(s.id).length === 0,
      }))
      .filter((x) => x.sansSujet || x.sansEncadreur)
  );
  sansSujet = computed(() => this.aCompleter().filter((x) => x.sansSujet).length);

  recents = computed(() => [...this.data.stagiaires()].sort((a, b) => b.id - a.id).slice(0, 6));

  sujetDe(id: number): string {
    return this.data.getSujetsByStagiaire(id)[0]?.titre ?? '';
  }

  // ---------- Graphiques ----------
  legende = computed(() => {
    const tot = this.total() || 1;
    return this.data.filieres().map((f, i) => {
      const n = this.data.nbStagiairesFiliere(f.id);
      return { nom: f.nom, niveau: f.niveau, n, pct: Math.round((n / tot) * 100), couleur: PALETTE[i % PALETTE.length] };
    });
  });

  donutFilieres = computed<ChartConfiguration<'doughnut'>>(() => ({
    type: 'doughnut',
    data: {
      labels: this.legende().map((l) => l.nom),
      datasets: [{ data: this.legende().map((l) => l.n), backgroundColor: this.legende().map((l) => l.couleur), borderColor: 'transparent', borderWidth: 2 }],
    },
    options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false } } },
  }));

  // Pour chaque filière : stagiaires acceptés sans sujet face aux sujets disponibles
  // (les sujets « toutes filières » comptent pour chaque filière)
  offreDemande = computed<ChartConfiguration<'bar'>>(() => {
    const filieres = this.data.filieres();
    const sujets = this.data.sujets();
    const acceptes = this.acceptes();
    return {
      type: 'bar',
      data: {
        labels: filieres.map((f) => f.nom),
        datasets: [
          {
            label: 'Stagiaires sans sujet',
            data: filieres.map((f) => acceptes.filter((s) => s.filiereId === f.id && this.data.getSujetsByStagiaire(s.id).length === 0).length),
            backgroundColor: COULEURS.ambre,
            borderRadius: 4,
            maxBarThickness: 28,
          },
          {
            label: 'Sujets disponibles',
            data: filieres.map((f) => sujets.filter((s) => s.stagiaireId === null && (s.statutValidation ?? 'approuve') === 'approuve' && (s.filiereId === f.id || s.filiereId === null)).length),
            backgroundColor: COULEURS.marine,
            borderRadius: 4,
            maxBarThickness: 28,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          y: { beginAtZero: true, ticks: { precision: 0 } },
          x: { grid: { display: false } },
        },
        plugins: { legend: { position: 'bottom' } },
      },
    };
  });
}
