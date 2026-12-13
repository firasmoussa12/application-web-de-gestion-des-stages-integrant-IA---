import { CommonModule } from '@angular/common';
import { AfterViewInit, Component, ElementRef, EventEmitter, Output, ViewChild, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { ThemeService } from '../services/theme.service';
import { IconComponent } from './icon.component';
import { MENUS } from './navigation';

interface Entree { id: string; groupe: string; label: string; detail?: string; icon: string; action: () => void; }

const normaliser = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Recherche globale (Ctrl / ⌘ + K) : pages accessibles au rôle, et pour
 * l'administrateur ou l'encadreur, les stagiaires, encadreurs et sujets déjà
 * chargés par DataService (aucune requête supplémentaire, aucune donnée fictive).
 */
@Component({
  selector: 'app-command-palette',
  standalone: true,
  imports: [CommonModule, FormsModule, IconComponent],
  template: `
    <div class="modal-backdrop cmdk-backdrop" (click)="fermer.emit()">
      <div class="cmdk" role="dialog" aria-modal="true" aria-label="Recherche" (click)="$event.stopPropagation()">
        <div class="cmdk-input">
          <app-icon name="search"></app-icon>
          <input #champ type="text" [ngModel]="q()" (ngModelChange)="q.set($event); actif.set(0)" (keydown)="clavier($event)"
                 placeholder="Rechercher une page, un stagiaire, un sujet…" aria-label="Rechercher"
                 role="combobox" aria-expanded="true" aria-controls="cmdk-liste" [attr.aria-activedescendant]="'cmdk-' + actif()" />
          <kbd>Échap</kbd>
        </div>
        <div class="cmdk-list" id="cmdk-liste" role="listbox">
          @for (g of groupes(); track g.nom) {
            <p class="cmdk-group">{{ g.nom }}</p>
            @for (e of g.entrees; track e.id) {
              <button type="button" class="cmdk-item" role="option" [id]="'cmdk-' + e.index" [class.active]="e.index === actif()"
                      [attr.aria-selected]="e.index === actif()" (mouseenter)="actif.set(e.index)" (click)="executer(e)">
                <span class="cmdk-ico"><app-icon [name]="e.icon"></app-icon></span>
                <span class="cmdk-txt"><b>{{ e.label }}</b>@if (e.detail) {<small>{{ e.detail }}</small>}</span>
                <app-icon class="cmdk-go" name="corner-down-left"></app-icon>
              </button>
            }
          } @empty {
            <div class="empty-state"><app-icon name="search-x"></app-icon><b>Aucun résultat</b><p>Essayez un autre mot-clé.</p></div>
          }
        </div>
        <div class="cmdk-foot">
          <span><kbd>↑</kbd><kbd>↓</kbd> naviguer</span>
          <span><kbd>↵</kbd> ouvrir</span>
          <span class="mr-auto"></span>
          <span>{{ resultats().length }} résultat(s)</span>
        </div>
      </div>
    </div>
  `,
})
export class CommandPaletteComponent implements AfterViewInit {
  @Output() fermer = new EventEmitter<void>();
  @Output() deconnexion = new EventEmitter<void>();
  @ViewChild('champ') champ!: ElementRef<HTMLInputElement>;

  private router = inject(Router);
  private auth = inject(AuthService);
  private data = inject(DataService);
  private theme = inject(ThemeService);

  q = signal('');
  actif = signal(0);

  private toutes = computed<Entree[]>(() => {
    const role = this.auth.role() ?? '';
    const aller = (url: string) => () => this.router.navigateByUrl(url);
    const liste: Entree[] = [];
    for (const g of MENUS[role] ?? []) {
      for (const l of g.liens) liste.push({ id: 'p' + l.to, groupe: 'Pages', label: l.label, detail: g.titre, icon: l.icon, action: aller(l.to) });
    }
    if (role === 'admin') {
      liste.push(
        { id: 'a-stag', groupe: 'Actions', label: 'Ajouter un stagiaire', icon: 'user-plus', action: aller('/stagiaires/ajouter') },
        { id: 'a-enc', groupe: 'Actions', label: 'Ajouter un encadreur', icon: 'user-plus', action: aller('/encadreurs/ajouter') },
        { id: 'a-suj', groupe: 'Actions', label: 'Nouveau sujet de stage', icon: 'book-plus', action: aller('/sujets/ajouter') },
      );
      for (const s of this.data.stagiaires()) {
        const url = s.statut === 'en_attente' ? '/inscriptions' : `/stagiaires/modifier/${s.id}`;
        liste.push({ id: 's' + s.id, groupe: 'Stagiaires', label: `${s.prenom} ${s.nom}`, detail: s.email, icon: 'graduation-cap', action: aller(url) });
      }
      for (const e of this.data.encadreurs()) {
        liste.push({ id: 'e' + e.id, groupe: 'Encadreurs', label: `${e.prenom} ${e.nom}`, detail: e.fonction, icon: 'users', action: aller(`/encadreurs/modifier/${e.id}`) });
      }
      for (const s of this.data.sujets()) {
        liste.push({ id: 'j' + s.id, groupe: 'Sujets', label: s.titre, detail: s.filiereNom ?? 'Toutes filières', icon: 'book-open', action: aller(`/sujets/modifier/${s.id}`) });
      }
    } else if (role === 'encadreur') {
      for (const s of this.data.stagiaires()) {
        liste.push({ id: 's' + s.id, groupe: 'Mes stagiaires', label: `${s.prenom} ${s.nom}`, detail: s.email, icon: 'graduation-cap', action: aller(`/encadreur/stagiaires/${s.id}`) });
      }
    }
    liste.push(
      { id: 't', groupe: 'Préférences', label: this.theme.sombre() ? 'Passer en mode clair' : 'Passer en mode sombre', icon: this.theme.sombre() ? 'sun' : 'moon', action: () => this.theme.basculer() },
      { id: 'x', groupe: 'Préférences', label: 'Se déconnecter', icon: 'log-out', action: () => this.deconnexion.emit() },
    );
    return liste;
  });

  resultats = computed(() => {
    const mots = normaliser(this.q().trim()).split(/\s+/).filter(Boolean);
    const r = mots.length
      ? this.toutes().filter((e) => { const t = normaliser(`${e.label} ${e.detail ?? ''} ${e.groupe}`); return mots.every((m) => t.includes(m)); })
      : this.toutes().filter((e) => e.groupe === 'Pages' || e.groupe === 'Actions' || e.groupe === 'Préférences');
    return r.slice(0, 40);
  });

  groupes = computed(() => {
    const map = new Map<string, (Entree & { index: number })[]>();
    this.resultats().forEach((e, index) => {
      if (!map.has(e.groupe)) map.set(e.groupe, []);
      map.get(e.groupe)!.push({ ...e, index });
    });
    return Array.from(map, ([nom, entrees]) => ({ nom, entrees }));
  });

  ngAfterViewInit(): void {
    setTimeout(() => this.champ?.nativeElement.focus());
  }

  clavier(e: KeyboardEvent): void {
    const n = this.resultats().length;
    if (e.key === 'ArrowDown') { e.preventDefault(); this.actif.set(n ? (this.actif() + 1) % n : 0); this.defiler(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); this.actif.set(n ? (this.actif() - 1 + n) % n : 0); this.defiler(); }
    else if (e.key === 'Enter') { e.preventDefault(); const r = this.resultats()[this.actif()]; if (r) this.executer(r); }
    else if (e.key === 'Escape') { e.preventDefault(); this.fermer.emit(); }
  }

  executer(e: Entree): void {
    this.fermer.emit();
    e.action();
  }

  private defiler(): void {
    setTimeout(() => document.getElementById('cmdk-' + this.actif())?.scrollIntoView({ block: 'nearest' }));
  }
}
