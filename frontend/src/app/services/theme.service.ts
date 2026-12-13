import { Injectable, computed, signal } from '@angular/core';

export type PreferenceTheme = 'light' | 'dark' | 'system';

const CLE = 'stage-theme';

/**
 * Gestion du thème clair / sombre.
 * - Préférence enregistrée dans localStorage (« light », « dark » ou « system »).
 * - « system » suit la préférence du système et ses changements en direct.
 * - Le script de index.html applique le thème avant l'affichage (pas de flash).
 */
@Injectable({ providedIn: 'root' })
export class ThemeService {
  private media = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  private systemeSombre = signal(this.media?.matches ?? false);

  preference = signal<PreferenceTheme>(this.lirePreference());
  sombre = computed(() => (this.preference() === 'system' ? this.systemeSombre() : this.preference() === 'dark'));

  constructor() {
    this.media?.addEventListener?.('change', (e) => {
      this.systemeSombre.set(e.matches);
      if (this.preference() === 'system') this.appliquer(true);
    });
    this.appliquer(false);
  }

  /** Bascule clair ↔ sombre (la préférence devient explicite). */
  basculer(): void {
    this.definir(this.sombre() ? 'light' : 'dark');
  }

  definir(p: PreferenceTheme): void {
    this.preference.set(p);
    try {
      localStorage.setItem(CLE, p);
    } catch { /* stockage indisponible (navigation privée) */ }
    this.appliquer(true);
  }

  private appliquer(anime: boolean): void {
    const racine = document.documentElement;
    if (anime) {
      racine.classList.add('theme-transition');
      window.setTimeout(() => racine.classList.remove('theme-transition'), 320);
    }
    racine.classList.toggle('dark', this.sombre());
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', this.sombre() ? '#070b16' : '#f8fafc');
  }

  private lirePreference(): PreferenceTheme {
    try {
      const v = localStorage.getItem(CLE);
      return v === 'light' || v === 'dark' || v === 'system' ? v : 'system';
    } catch {
      return 'system';
    }
  }
}
