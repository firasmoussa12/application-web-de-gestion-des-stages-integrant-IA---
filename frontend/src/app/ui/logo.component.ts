import { ChangeDetectionStrategy, Component, Input } from '@angular/core';

/** Logo de l'application : monogramme (chapeau de diplômé + trajectoire) et nom. */
@Component({
  selector: 'app-logo',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <span class="logo-mark" aria-hidden="true">
      <svg viewBox="0 0 32 32" fill="none">
        <defs>
          <linearGradient id="lg-logo" x1="2" y1="2" x2="30" y2="30" gradientUnits="userSpaceOnUse">
            <stop stop-color="#4F46E5" /><stop offset="1" stop-color="#8B5CF6" />
          </linearGradient>
        </defs>
        <rect width="32" height="32" rx="9" fill="url(#lg-logo)" />
        <path d="M16 8.5 6.5 13l9.5 4.5 9.5-4.5L16 8.5Z" fill="#fff" />
        <path d="M10.5 15.2v4.1c0 1.5 2.5 3.2 5.5 3.2s5.5-1.7 5.5-3.2v-4.1L16 17.8l-5.5-2.6Z" fill="#fff" fill-opacity=".72" />
        <path d="M24.6 13.6v5.2" stroke="#5EEAD4" stroke-width="1.8" stroke-linecap="round" />
        <circle cx="24.6" cy="20.4" r="1.6" fill="#5EEAD4" />
      </svg>
    </span>
    @if (!compact) {
      <span class="logo-text">
        <b>Gestion des stages</b>
        @if (sousTitre) { <small>{{ sousTitre }}</small> }
      </span>
    }
  `,
  host: { class: 'logo' },
})
export class LogoComponent {
  @Input() compact = false;
  @Input() sousTitre = '';
}
