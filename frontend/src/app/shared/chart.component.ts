import { AfterViewInit, Component, ElementRef, Input, OnChanges, OnDestroy, ViewChild, effect, inject } from '@angular/core';
import { Chart, ChartConfiguration } from 'chart.js/auto';
import { ThemeService } from '../services/theme.service';

// ---- Thème commun à tous les graphiques ----
Chart.defaults.font.family = "'Inter Variable', 'Inter', system-ui, sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.animation = { duration: 450, easing: 'easeOutQuart' };
Chart.defaults.plugins.legend.labels.usePointStyle = true;
Chart.defaults.plugins.legend.labels.pointStyle = 'circle';
Chart.defaults.plugins.legend.labels.boxWidth = 7;
Chart.defaults.plugins.legend.labels.boxHeight = 7;
Chart.defaults.plugins.legend.labels.padding = 14;
Chart.defaults.plugins.tooltip.titleColor = '#ffffff';
Chart.defaults.plugins.tooltip.bodyColor = '#e2e8f0';
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;
Chart.defaults.plugins.tooltip.boxPadding = 4;
Chart.defaults.plugins.tooltip.titleFont = { weight: 600 };
Chart.defaults.elements.bar.borderRadius = 6;
Chart.defaults.elements.arc.borderWidth = 0;
Chart.defaults.elements.line.tension = 0.35;
Chart.defaults.elements.point.radius = 3;

/** Couleurs du design system (palette imposée + nuances). */
export const COULEURS = {
  marine: '#4f46e5',
  bleu: '#818cf8',
  bleuClair: '#c7d2fe',
  accent: '#14b8a6',
  accentClair: '#99f6e4',
  violet: '#8b5cf6',
  gris: '#cbd5e1',
  vert: '#10b981',
  rouge: '#ef4444',
  ambre: '#f59e0b',
};

/** Palette catégorielle (filières, séries multiples) : indigo, turquoise, violet, ambre, rose, ardoise. */
export const PALETTE = ['#4f46e5', '#14b8a6', '#8b5cf6', '#f59e0b', '#ec4899', '#64748b'];

/** Lit les jetons CSS du thème courant et les applique aux valeurs par défaut de Chart.js. */
function appliquerTheme(): void {
  const css = getComputedStyle(document.documentElement);
  const v = (nom: string, defaut: string) => css.getPropertyValue(nom).trim() || defaut;
  Chart.defaults.color = v('--chart-text', '#64748b');
  Chart.defaults.borderColor = v('--chart-grid', 'rgba(100,116,139,.14)');
  Chart.defaults.plugins.tooltip.backgroundColor = v('--chart-tooltip', '#0f172a');
}

/**
 * Enveloppe autour de Chart.js : on lui passe une configuration, elle dessine.
 * Se redessine automatiquement au changement de thème (couleurs des axes, grilles, infobulles).
 */
@Component({
  selector: 'app-chart',
  standalone: true,
  template: '<canvas #canvas></canvas>',
  styles: [':host { display: block; position: relative; width: 100%; height: 100%; }'],
})
export class ChartComponent implements AfterViewInit, OnChanges, OnDestroy {
  @Input({ required: true }) config!: ChartConfiguration<any>;
  @ViewChild('canvas') private canvas?: ElementRef<HTMLCanvasElement>;

  private chart?: Chart;
  private theme = inject(ThemeService);

  constructor() {
    effect(() => {
      this.theme.sombre();
      // laisse la classe .dark s'appliquer avant de relire les variables CSS
      setTimeout(() => this.dessiner(), 0);
    });
  }

  ngAfterViewInit(): void {
    this.dessiner();
  }

  ngOnChanges(): void {
    if (this.canvas) {
      this.dessiner();
    }
  }

  ngOnDestroy(): void {
    this.chart?.destroy();
  }

  private dessiner(): void {
    this.chart?.destroy();
    if (!this.canvas || !this.config) {
      return;
    }
    appliquerTheme();
    this.chart = new Chart(this.canvas.nativeElement, this.config);
  }
}
