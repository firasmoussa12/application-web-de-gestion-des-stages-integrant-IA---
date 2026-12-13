import { Component, inject } from '@angular/core';
import { Location } from '@angular/common';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { IconComponent } from '../ui/icon.component';

/** Page 404 : adresse inconnue. */
@Component({
  selector: 'app-not-found',
  standalone: true,
  imports: [RouterLink, IconComponent],
  template: `
    <section class="nf">
      <div class="nf-card">
        <svg class="nf-illu" viewBox="0 0 360 200" fill="none" aria-hidden="true">
          <defs>
            <linearGradient id="nf-g" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#4F46E5"/><stop offset="1" stop-color="#8B5CF6"/></linearGradient>
          </defs>
          <text x="180" y="150" text-anchor="middle" class="nf-code" fill="url(#nf-g)">404</text>
          <g class="nf-compass">
            <circle cx="180" cy="104" r="34" fill="var(--surface)" stroke="url(#nf-g)" stroke-width="4"/>
            <path d="M193 91 186 110 167 117l7-19 19-7Z" fill="url(#nf-g)"/>
            <circle cx="180" cy="104" r="3.5" fill="var(--surface)"/>
          </g>
          <path d="M40 182h280" stroke="var(--border)" stroke-width="2" stroke-dasharray="4 8" stroke-linecap="round"/>
        </svg>
        <h1>Page introuvable</h1>
        <p>L'adresse <code>{{ chemin }}</code> ne correspond à aucune page. Elle a peut-être été déplacée, ou le lien est incomplet.</p>
        <div class="nf-actions">
          <button type="button" class="btn-secondary" (click)="retour()"><app-icon name="arrow-left"></app-icon> Page précédente</button>
          @if (auth.isLoggedIn()) {
            <a class="btn" [routerLink]="auth.espace()"><app-icon name="layout-dashboard"></app-icon> Mon tableau de bord</a>
          } @else {
            <a class="btn" routerLink="/"><app-icon name="house"></app-icon> Retour à l'accueil</a>
          }
        </div>
      </div>
    </section>
  `,
  styles: [`
    .nf { min-height: calc(100vh - var(--topbar-h) - 2rem); display: grid; place-items: center; padding: 2rem 1rem; }
    .nf-card { max-width: 520px; text-align: center; display: grid; justify-items: center; gap: 0.75rem; }
    .nf-illu { width: min(360px, 100%); height: auto; }
    .nf-code { font: 800 120px/1 var(--font-display); letter-spacing: -0.04em; opacity: 0.14; }
    .nf-compass { transform-box: fill-box; transform-origin: center; animation: nf-wobble 4s ease-in-out infinite; }
    @keyframes nf-wobble { 0%, 100% { transform: rotate(-12deg); } 50% { transform: rotate(14deg); } }
    h1 { font-size: 1.6rem; }
    p { color: var(--text-3); }
    .nf-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-top: 0.5rem; }
  `],
})
export class NotFoundComponent {
  auth = inject(AuthService);
  private location = inject(Location);
  chemin = inject(Router).url;
  retour(): void { this.location.back(); }
}
