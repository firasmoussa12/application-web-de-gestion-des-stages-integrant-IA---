import { ChangeDetectionStrategy, Component } from '@angular/core';

/**
 * Illustration vectorielle décorative (éducation & stages) des pages d'authentification :
 * diplômé, porte-documents, parcours de stage en étapes, calendrier et étincelles IA.
 * Purement illustrative : aucune donnée affichée.
 */
@Component({
  selector: 'app-auth-illustration',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'auth-illu', 'aria-hidden': 'true' },
  template: `
  <svg viewBox="0 0 520 380" fill="none" xmlns="http://www.w3.org/2000/svg">
    <defs>
      <linearGradient id="ai-card" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#ffffff" stop-opacity=".16"/><stop offset="1" stop-color="#ffffff" stop-opacity=".05"/></linearGradient>
      <linearGradient id="ai-brand" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#818CF8"/><stop offset="1" stop-color="#C084FC"/></linearGradient>
      <linearGradient id="ai-teal" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#14B8A6"/><stop offset="1" stop-color="#5EEAD4"/></linearGradient>
      <linearGradient id="ai-path" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#5EEAD4"/><stop offset=".5" stop-color="#A5B4FC"/><stop offset="1" stop-color="#C4B5FD"/></linearGradient>
      <filter id="ai-shadow" x="-20%" y="-20%" width="140%" height="160%"><feDropShadow dx="0" dy="14" stdDeviation="14" flood-color="#020617" flood-opacity=".45"/></filter>
    </defs>

    <!-- Halo -->
    <circle cx="260" cy="190" r="150" fill="#818CF8" fill-opacity=".08"/>
    <circle cx="260" cy="190" r="110" stroke="#fff" stroke-opacity=".07" stroke-dasharray="3 7"/>

    <!-- Parcours de stage -->
    <path class="illu-path" d="M60 300 C 140 300, 150 220, 230 220 S 340 140, 450 120" stroke="url(#ai-path)" stroke-width="3" stroke-linecap="round" stroke-dasharray="2 10"/>
    <g>
      <circle cx="60" cy="300" r="9" fill="#0F172A" stroke="#5EEAD4" stroke-width="3"/>
      <circle cx="230" cy="220" r="9" fill="#0F172A" stroke="#A5B4FC" stroke-width="3"/>
      <circle cx="450" cy="120" r="11" fill="url(#ai-brand)"/>
      <path d="m445 120 3.5 3.5 6.5-7" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
    </g>

    <!-- Carte principale : suivi du stage -->
    <g filter="url(#ai-shadow)" class="illu-float">
      <rect x="150" y="70" width="220" height="150" rx="18" fill="#1E1B4B" fill-opacity=".85"/>
      <rect x="150" y="70" width="220" height="150" rx="18" fill="url(#ai-card)" stroke="#fff" stroke-opacity=".14"/>
      <!-- chapeau de diplômé -->
      <rect x="168" y="88" width="40" height="40" rx="11" fill="url(#ai-brand)"/>
      <path d="M188 98 176 104l12 6 12-6-12-6Z" fill="#fff"/>
      <path d="M181 107v5c0 1.8 3.1 3.6 7 3.6s7-1.8 7-3.6v-5l-7 3.4-7-3.4Z" fill="#fff" fill-opacity=".75"/>
      <rect x="220" y="95" width="96" height="9" rx="4.5" fill="#fff" fill-opacity=".85"/>
      <rect x="220" y="111" width="64" height="7" rx="3.5" fill="#fff" fill-opacity=".35"/>
      <!-- barres de progression -->
      <rect x="168" y="146" width="184" height="8" rx="4" fill="#fff" fill-opacity=".12"/>
      <rect x="168" y="146" width="132" height="8" rx="4" fill="url(#ai-brand)"/>
      <rect x="168" y="166" width="184" height="8" rx="4" fill="#fff" fill-opacity=".12"/>
      <rect x="168" y="166" width="96" height="8" rx="4" fill="url(#ai-teal)"/>
      <rect x="168" y="186" width="184" height="8" rx="4" fill="#fff" fill-opacity=".12"/>
      <rect x="168" y="186" width="152" height="8" rx="4" fill="#A5B4FC" fill-opacity=".8"/>
    </g>

    <!-- Porte-documents (stage en entreprise) -->
    <g filter="url(#ai-shadow)" class="illu-float-2">
      <rect x="44" y="150" width="96" height="84" rx="16" fill="#0F172A" fill-opacity=".8" stroke="#fff" stroke-opacity=".12"/>
      <rect x="70" y="176" width="44" height="32" rx="6" stroke="#5EEAD4" stroke-width="2.6"/>
      <path d="M83 176v-5a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v5" stroke="#5EEAD4" stroke-width="2.6"/>
      <path d="M70 190h44" stroke="#5EEAD4" stroke-width="2.6"/>
    </g>

    <!-- Calendrier (échéances) -->
    <g filter="url(#ai-shadow)" class="illu-float-3">
      <rect x="380" y="180" width="104" height="104" rx="18" fill="#0F172A" fill-opacity=".8" stroke="#fff" stroke-opacity=".12"/>
      <rect x="398" y="200" width="68" height="62" rx="9" stroke="#C4B5FD" stroke-width="2.6"/>
      <path d="M398 216h68M414 193v13M450 193v13" stroke="#C4B5FD" stroke-width="2.6" stroke-linecap="round"/>
      <circle cx="417" cy="234" r="4" fill="#C4B5FD"/><circle cx="432" cy="234" r="4" fill="#C4B5FD" fill-opacity=".45"/><circle cx="447" cy="234" r="4" fill="#C4B5FD" fill-opacity=".45"/>
      <circle cx="417" cy="249" r="4" fill="#C4B5FD" fill-opacity=".45"/><circle cx="432" cy="249" r="4" fill="url(#ai-teal)"/>
    </g>

    <!-- Étincelles (IA) -->
    <g class="illu-sparkle">
      <path d="M402 58c2 10 6 14 16 16-10 2-14 6-16 16-2-10-6-14-16-16 10-2 14-6 16-16Z" fill="#FDE68A"/>
      <path d="M440 92c1 5 3 7 8 8-5 1-7 3-8 8-1-5-3-7-8-8 5-1 7-3 8-8Z" fill="#FDE68A" fill-opacity=".7"/>
      <path d="M110 86c1.2 6 3.6 8.4 9.6 9.6-6 1.2-8.4 3.6-9.6 9.6-1.2-6-3.6-8.4-9.6-9.6 6-1.2 8.4-3.6 9.6-9.6Z" fill="#A5B4FC"/>
    </g>

    <!-- Bulles d'avatar (encadrement) -->
    <g>
      <circle cx="268" cy="292" r="22" fill="#312E81" stroke="#fff" stroke-opacity=".2"/>
      <circle cx="268" cy="286" r="7" fill="#A5B4FC"/><path d="M255 304c2-7 7-10 13-10s11 3 13 10" fill="#A5B4FC"/>
      <circle cx="300" cy="300" r="18" fill="#134E4A" stroke="#fff" stroke-opacity=".2"/>
      <circle cx="300" cy="295" r="5.6" fill="#5EEAD4"/><path d="M290 309c1.6-5.6 5.6-8 10-8s8.4 2.4 10 8" fill="#5EEAD4"/>
    </g>
  </svg>
  `,
})
export class AuthIllustrationComponent {}
