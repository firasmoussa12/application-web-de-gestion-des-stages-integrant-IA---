import { CommonModule } from '@angular/common';
import { Component, DestroyRef, ElementRef, HostListener, computed, effect, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRouteSnapshot, NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { AuthService } from './services/auth.service';
import { DataService } from './services/data.service';
import { NotificationService } from './services/notification.service';
import { ThemeService } from './services/theme.service';
import { ResponsiveTablesService } from './ui/responsive-tables.service';
import { UiHostComponent } from './shared/ui-host.component';
import { NotificationsMenuComponent } from './shared/notifications-menu.component';
import { NotificationsEtat } from './shared/notifications-etat.service';
import { IconComponent } from './ui/icon.component';
import { LogoComponent } from './ui/logo.component';
import { CommandPaletteComponent } from './ui/command-palette.component';
import { Groupe, Lien, MENUS } from './ui/navigation';

const PAGES_PUBLIQUES = ['/login', '/inscription', '/mot-de-passe-oublie', '/reinitialiser-mot-de-passe', '/activer-compte'];
const PAGES_AUTH = PAGES_PUBLIQUES;
const CLE_SIDEBAR = 'stage-sidebar-reduite';

interface Miette { label: string; lien?: string; }

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, RouterOutlet, RouterLink, RouterLinkActive, UiHostComponent, NotificationsMenuComponent, IconComponent, LogoComponent, CommandPaletteComponent],
  templateUrl: './app.component.html',
  styleUrl: './app.component.css',
})
export class AppComponent {
  auth = inject(AuthService);
  data = inject(DataService);
  theme = inject(ThemeService);
  notifs = inject(NotificationsEtat);
  private router = inject(Router);
  private ns = inject(NotificationService);
  private hote = inject(ElementRef<HTMLElement>);

  menuOuvert = signal(false);
  profilOuvert = signal(false);
  recherche = signal(false);
  reduite = signal(this.lireReduite());
  annee = new Date().getFullYear();
  private url = signal(this.router.url);
  private titreRoute = signal('');
  readonly mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

  constructor() {
    inject(ResponsiveTablesService).demarrer();
    this.router.events
      .pipe(filter((e): e is NavigationEnd => e instanceof NavigationEnd), takeUntilDestroyed(inject(DestroyRef)))
      .subscribe((e) => {
        this.url.set(e.urlAfterRedirects);
        this.titreRoute.set(this.lireTitre(this.router.routerState.snapshot.root));
        this.menuOuvert.set(false);
        this.profilOuvert.set(false);
      });
    // Cloche et compteur de messages : actifs uniquement pour un utilisateur connecté
    effect(() => (this.auth.isLoggedIn() ? this.notifs.demarrer() : this.notifs.arreter()), { allowSignalWrites: true });
  }

  private chemin = computed(() => this.url().split(/[?#]/)[0] || '/');

  /** Mise en page publique (accueil, connexion…) ou espace connecté avec barre latérale. */
  espaceConnecte = computed(() => {
    const c = this.chemin();
    const publique = c === '/' || PAGES_PUBLIQUES.some((p) => c === p || c.startsWith(p + '/'));
    return this.auth.isLoggedIn() && !publique;
  });

  /** Pages d'authentification : plein écran, sans en-tête public. */
  pageAuth = computed(() => PAGES_AUTH.some((p) => this.chemin() === p || this.chemin().startsWith(p + '/')));

  nbAttente = computed(() => this.data.stagiaires().filter((s) => s.statut === 'en_attente').length);
  nbProposes = computed(() => this.data.sujets().filter((s) => s.statutValidation === 'propose').length);

  menu = computed<Groupe[]>(() => MENUS[this.auth.role() ?? ''] ?? []);

  badge(l: Lien): number {
    return l.badge === 'attente' ? this.nbAttente() : l.badge === 'messages' ? this.notifs.messagesNonLus() : l.badge === 'proposes' ? this.nbProposes() : 0;
  }

  titreEspace = computed(() => ({ admin: 'Espace administrateur', encadreur: 'Espace encadreur', stagiaire: 'Espace stagiaire' } as Record<string, string>)[this.auth.role() ?? 'stagiaire']);

  initiales = computed(() => {
    const nom = (this.auth.currentUser() || '?').trim();
    const mots = nom.split(/\s+/);
    return ((mots[0]?.[0] ?? '') + (mots.length > 1 ? mots[mots.length - 1][0] : '')).toUpperCase() || '?';
  });

  espace = computed(() => this.auth.espace());

  /** Lien du menu correspondant à la page courante (préfixe le plus long). */
  private lienCourant = computed<Lien | null>(() => {
    const c = this.chemin();
    let meilleur: Lien | null = null;
    for (const g of this.menu()) {
      for (const l of g.liens) {
        if ((c === l.to || c.startsWith(l.to + '/')) && (!meilleur || l.to.length > meilleur.to.length)) meilleur = l;
      }
    }
    return meilleur;
  });

  titrePage = computed(() => this.titreRoute() || this.lienCourant()?.label || this.titreEspace());

  filAriane = computed<Miette[]>(() => {
    const miettes: Miette[] = [{ label: this.titreEspace(), lien: this.espace() }];
    const l = this.lienCourant();
    const c = this.chemin();
    if (c !== this.espace() && l && l.to !== this.espace()) {
      if (l.to === c) {
        miettes.push({ label: l.label });
        return miettes;
      }
      miettes.push({ label: l.label, lien: l.to });
    }
    miettes.push({ label: this.titrePage() });
    return miettes;
  });

  private lireTitre(snap: ActivatedRouteSnapshot): string {
    let t = '';
    let n: ActivatedRouteSnapshot | null = snap;
    while (n) {
      if (n.title) t = n.title;
      n = n.firstChild;
    }
    return t.split(' — ')[0].trim();
  }

  basculerReduite(): void {
    const v = !this.reduite();
    this.reduite.set(v);
    try { localStorage.setItem(CLE_SIDEBAR, v ? '1' : '0'); } catch { /* stockage indisponible */ }
  }

  private lireReduite(): boolean {
    try { return localStorage.getItem(CLE_SIDEBAR) === '1'; } catch { return false; }
  }

  @HostListener('document:keydown', ['$event'])
  clavier(e: KeyboardEvent): void {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && this.espaceConnecte()) {
      e.preventDefault();
      this.recherche.set(!this.recherche());
    } else if (e.key === 'Escape') {
      this.menuOuvert.set(false);
      this.profilOuvert.set(false);
    }
  }

  @HostListener('document:click', ['$event'])
  clicExterieur(e: MouseEvent): void {
    if (!this.profilOuvert()) return;
    const zone = (this.hote.nativeElement as HTMLElement).querySelector('.profile-menu');
    if (zone && !zone.contains(e.target as Node)) this.profilOuvert.set(false);
  }

  async deconnexion(): Promise<void> {
    this.menuOuvert.set(false);
    this.profilOuvert.set(false);
    await this.auth.logout();
    this.data.vider();
    this.ns.info('Vous êtes déconnecté', 'À bientôt !');
    this.router.navigate(['/login']);
  }
}
