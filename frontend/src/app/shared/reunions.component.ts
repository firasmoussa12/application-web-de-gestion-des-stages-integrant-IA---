import { CommonModule } from '@angular/common';
import { Component, Input, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Reunion, Tache } from '../models/suivi.model';
import { Stagiaire } from '../models/stagiaire.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { CalendrierComponent, EvenementCalendrier } from './calendrier.component';
import { ModalComponent } from './modal.component';
import { STATUTS_REUNION, dateCourte, dateHeure, relatif, versDatetimeLocal } from './libelles';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

/**
 * Réunions : calendrier interactif (réunions + échéances), prochaines réunions,
 * historique. L'encadreur planifie, modifie, annule et rédige le compte rendu ;
 * le stagiaire consulte (il est notifié à chaque changement).
 */
@Component({
  selector: 'app-reunions',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, CalendrierComponent, ModalComponent],
  template: `
    <div class="section-head">
      <div class="segmented">
        <button type="button" [class.active]="vue() === 'calendrier'" (click)="vue.set('calendrier')"><app-icon name="calendar"></app-icon> Calendrier</button>
        <button type="button" [class.active]="vue() === 'liste'" (click)="vue.set('liste')"><app-icon name="list"></app-icon> Liste</button>
      </div>
      <button type="button" class="btn btn-sm" *ngIf="estEncadreur()" (click)="planifier()" [disabled]="!stagiairesDisponibles().length">
        <app-icon name="calendar-plus"></app-icon> Planifier une réunion
      </button>
    </div>

    <app-skeleton *ngIf="chargement(); else contenu" variant="list" [count]="4"></app-skeleton>
    <ng-template #contenu>
      <app-calendrier *ngIf="vue() === 'calendrier'" [evenements]="evenements()" (choisir)="ouvrirEvt($event)"
                      (jour)="estEncadreur() && planifier($event)"></app-calendrier>

      <div class="grid-2 mt" [class.single]="vue() === 'liste'">
        <section class="card">
          <div class="card-header"><h3><app-icon name="calendar-days"></app-icon> À venir</h3><span class="count">{{ aVenir().length }}</span></div>
          <div class="card-body stack-sm">
            <ng-container *ngFor="let r of aVenir()"><ng-container *ngTemplateOutlet="carte; context: { $implicit: r }"></ng-container></ng-container>
            <div class="empty-mini" *ngIf="!aVenir().length"><app-icon name="calendar-check"></app-icon><p>Aucune réunion planifiée.</p></div>
          </div>
        </section>
        <section class="card">
          <div class="card-header"><h3><app-icon name="history"></app-icon> Historique</h3><span class="count">{{ historique().length }}</span></div>
          <div class="card-body stack-sm">
            <ng-container *ngFor="let r of historique()"><ng-container *ngTemplateOutlet="carte; context: { $implicit: r }"></ng-container></ng-container>
            <div class="empty-mini" *ngIf="!historique().length"><app-icon name="archive"></app-icon><p>Aucune réunion passée.</p></div>
          </div>
        </section>
      </div>
    </ng-template>

    <ng-template #carte let-r>
      <article class="meeting" [attr.data-statut]="r.statut">
        <div class="meeting-date">
          <b>{{ jourNum(r.debut) }}</b><small>{{ moisCourt(r.debut) }}</small>
        </div>
        <div class="meeting-body">
          <div class="meeting-top">
            <h4>{{ r.titre }}</h4>
            <span class="badge" [ngClass]="statuts[r.statut].badge">{{ statuts[r.statut].libelle }}</span>
          </div>
          <p class="muted small"><app-icon name="clock"></app-icon> {{ dateHeure(r.debut) }} · {{ r.dureeMinutes }} min
            <ng-container *ngIf="!estEncadreur()"> · avec {{ r.encadreurNom }}</ng-container>
            <ng-container *ngIf="estEncadreur()"> · {{ r.stagiaireNom }}</ng-container></p>
          <p class="small" *ngIf="r.lieu"><app-icon name="map-pin"></app-icon> {{ r.lieu }}</p>
          <p class="pre small" *ngIf="r.ordreDuJour"><b>Ordre du jour :</b> {{ r.ordreDuJour }}</p>
          <p class="small text-danger" *ngIf="r.statut === 'annulee' && r.motifAnnulation">Motif : {{ r.motifAnnulation }}</p>
          <details *ngIf="r.compteRendu" class="cr"><summary>Compte rendu</summary><p class="pre">{{ r.compteRendu }}</p></details>
          <div class="meeting-actions">
            <a *ngIf="r.lienVisio && r.statut === 'planifiee'" class="btn btn-sm" [href]="r.lienVisio" target="_blank" rel="noopener noreferrer"><app-icon name="video"></app-icon> Rejoindre</a>
            <ng-container *ngIf="estEncadreur()">
              <button type="button" class="btn-secondary btn-sm" *ngIf="r.statut === 'planifiee'" (click)="editer(r)"><app-icon name="pencil"></app-icon> Modifier</button>
              <button type="button" class="btn-secondary btn-sm" *ngIf="r.statut !== 'annulee'" (click)="ouvrirCr(r)"><app-icon name="book-open"></app-icon> {{ r.compteRendu ? 'Modifier le compte rendu' : 'Compte rendu' }}</button>
              <button type="button" class="btn-danger btn-sm" *ngIf="r.statut === 'planifiee'" (click)="annuler(r)"><app-icon name="circle-x"></app-icon> Annuler</button>
            </ng-container>
          </div>
        </div>
      </article>
    </ng-template>

    <!-- Planification / modification -->
    <app-modal *ngIf="form()" [titre]="edition ? 'Modifier la réunion' : 'Planifier une réunion'" (fermer)="form.set(false)">
      <form class="form" id="form-reunion" (ngSubmit)="enregistrer()">
        <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
        <div class="field" *ngIf="!edition && !stagiaireId">
          <label for="r-stag">Stagiaire <span class="req">*</span></label>
          <select id="r-stag" name="stagiaireId" [(ngModel)]="m.stagiaireId" required>
            <option *ngFor="let s of stagiairesDisponibles()" [ngValue]="s.id">{{ s.prenom }} {{ s.nom }}</option>
          </select>
        </div>
        <div class="field"><label for="r-titre">Titre <span class="req">*</span></label><input id="r-titre" name="titre" [(ngModel)]="m.titre" maxlength="200" required placeholder="Point d'avancement hebdomadaire"></div>
        <div class="form-grid">
          <div class="field"><label for="r-debut">Date et heure <span class="req">*</span></label><input id="r-debut" type="datetime-local" name="debut" [(ngModel)]="m.debut" required></div>
          <div class="field"><label for="r-duree">Durée</label>
            <select id="r-duree" name="duree" [(ngModel)]="m.dureeMinutes"><option *ngFor="let d of durees" [ngValue]="d">{{ d }} min</option></select></div>
        </div>
        <div class="field"><label for="r-odj">Ordre du jour</label><textarea id="r-odj" name="odj" rows="3" [(ngModel)]="m.ordreDuJour" maxlength="5000"></textarea></div>
        <div class="form-grid">
          <div class="field"><label for="r-lieu">Lieu <span class="opt">(facultatif)</span></label><input id="r-lieu" name="lieu" [(ngModel)]="m.lieu" maxlength="200" placeholder="Salle B12"></div>
          <div class="field"><label for="r-visio">Lien de visioconférence <span class="opt">(facultatif)</span></label><input id="r-visio" type="url" name="visio" [(ngModel)]="m.lienVisio" maxlength="500" placeholder="https://…"></div>
        </div>
      </form>
      <ng-container pied>
        <button type="button" class="btn-secondary" (click)="form.set(false)">Annuler</button>
        <button type="submit" form="form-reunion" class="btn" [disabled]="occupe() || !m.titre.trim() || !m.debut || !m.stagiaireId"><app-icon name="check"></app-icon> {{ edition ? 'Enregistrer' : 'Planifier' }}</button>
      </ng-container>
    </app-modal>

    <!-- Compte rendu -->
    <app-modal *ngIf="crReunion() as r" titre="Compte rendu" [sousTitre]="r.titre" (fermer)="crReunion.set(null)">
      <div class="field"><label for="cr">Compte rendu de la réunion</label><textarea id="cr" rows="8" [(ngModel)]="crTexte" maxlength="10000"></textarea></div>
      <p class="field-hint">La réunion sera marquée « terminée » et le stagiaire notifié.</p>
      <ng-container pied>
        <button type="button" class="btn-secondary" (click)="crReunion.set(null)">Annuler</button>
        <button type="button" class="btn" (click)="enregistrerCr(r)" [disabled]="occupe() || !crTexte.trim()">Enregistrer</button>
      </ng-container>
    </app-modal>

    <!-- Détail d'un événement du calendrier -->
    <app-modal *ngIf="detailTache() as t" [titre]="t.titre" sousTitre="Échéance de tâche" (fermer)="detailTache.set(null)">
      <p><app-icon name="calendar"></app-icon> À rendre le {{ dateCourte(t.dateLimite) }}</p>
      <p class="muted small" *ngIf="t.stagiaireNom">{{ t.stagiaireNom }}</p>
      <p class="pre" *ngIf="t.description">{{ t.description }}</p>
    </app-modal>
  `,
})
export class ReunionsComponent implements OnInit {
  /** Restreint l'affichage (et la planification) à un stagiaire. */
  @Input() stagiaireId: number | null = null;
  @Input() set stagiaires(v: Stagiaire[]) { this.sStagiaires.set(v ?? []); }
  @Input() set echeances(v: Tache[]) { this.sEcheances.set(v ?? []); }
  @Input() set debutStage(v: string | null | undefined) { this.sDebut.set(v ?? null); }
  @Input() set finStage(v: string | null | undefined) { this.sFin.set(v ?? null); }
  sStagiaires = signal<Stagiaire[]>([]);
  sEcheances = signal<Tache[]>([]);
  sDebut = signal<string | null>(null);
  sFin = signal<string | null>(null);

  private suivi = inject(SuiviService);
  private auth = inject(AuthService);
  private ns = inject(NotificationService);
  statuts: Record<string, { libelle: string; badge: string }> = STATUTS_REUNION;
  dateHeure = dateHeure;
  dateCourte = dateCourte;
  relatif = relatif;
  durees = [15, 30, 45, 60, 90, 120, 180];

  vue = signal<'calendrier' | 'liste'>('calendrier');
  reunions = signal<Reunion[]>([]);
  chargement = signal(true);
  form = signal(false);
  occupe = signal(false);
  erreur = signal('');
  crReunion = signal<Reunion | null>(null);
  detailTache = signal<Tache | null>(null);
  crTexte = '';
  edition: Reunion | null = null;
  m = this.vide();

  estEncadreur = computed(() => this.auth.role() === 'encadreur');
  stagiairesDisponibles = computed(() => (this.stagiaireId ? this.sStagiaires().filter((s) => s.id === this.stagiaireId) : this.sStagiaires()));
  aVenir = computed(() => this.reunions().filter((r) => r.statut === 'planifiee' && !r.passee).sort((a, b) => a.debut.localeCompare(b.debut)));
  historique = computed(() => this.reunions().filter((r) => r.statut !== 'planifiee' || r.passee));

  evenements = computed<EvenementCalendrier[]>(() => {
    const evts: EvenementCalendrier[] = this.reunions().map((r) => ({
      id: 'r' + r.id, date: r.debut, titre: r.titre + (this.estEncadreur() && !this.stagiaireId ? ' · ' + r.stagiaireNom : ''),
      type: 'reunion', ton: r.statut === 'annulee' ? 'danger' : r.statut === 'terminee' ? 'success' : 'info', donnees: r,
    }));
    for (const t of this.sEcheances().filter((x) => x.dateLimite && x.statut !== 'terminee')) {
      evts.push({ id: 't' + t.id, date: t.dateLimite!, titre: t.titre, type: 'echeance', ton: t.enRetard ? 'danger' : 'warning', donnees: t });
    }
    if (this.sDebut()) evts.push({ id: 'debut', date: this.sDebut()!, titre: 'Début du stage', type: 'jalon' });
    if (this.sFin()) evts.push({ id: 'fin', date: this.sFin()!, titre: 'Fin du stage', type: 'jalon' });
    return evts;
  });

  async ngOnInit(): Promise<void> {
    await this.charger();
  }

  async charger(): Promise<void> {
    try {
      this.reunions.set(await this.suivi.reunions(this.stagiaireId ?? undefined));
    } catch (e) {
      this.ns.erreur('Réunions indisponibles', ApiService.message(e));
    } finally {
      this.chargement.set(false);
    }
  }

  private vide() {
    return { stagiaireId: null as number | null, titre: '', debut: '', dureeMinutes: 60, ordreDuJour: '', lieu: '', lienVisio: '' };
  }

  jourNum(d: string): string { return String(new Date(d.replace(' ', 'T')).getDate()); }
  moisCourt(d: string): string { return new Date(d.replace(' ', 'T')).toLocaleDateString('fr-FR', { month: 'short' }); }

  planifier(jour?: string): void {
    this.edition = null;
    this.m = this.vide();
    this.m.stagiaireId = this.stagiaireId ?? this.stagiairesDisponibles()[0]?.id ?? null;
    if (jour && jour >= new Date().toISOString().slice(0, 10)) this.m.debut = jour + 'T10:00';
    this.erreur.set('');
    this.form.set(true);
  }

  editer(r: Reunion): void {
    this.edition = r;
    this.m = { stagiaireId: r.stagiaireId, titre: r.titre, debut: versDatetimeLocal(r.debut), dureeMinutes: r.dureeMinutes, ordreDuJour: r.ordreDuJour ?? '', lieu: r.lieu ?? '', lienVisio: r.lienVisio ?? '' };
    this.erreur.set('');
    this.form.set(true);
  }

  ouvrirEvt(e: EvenementCalendrier): void {
    if (e.type === 'reunion') {
      const r = e.donnees as Reunion;
      if (this.estEncadreur() && r.statut === 'planifiee') this.editer(r);
      else this.vue.set('liste');
    } else if (e.type === 'echeance') {
      this.detailTache.set(e.donnees as Tache);
    }
  }

  async enregistrer(): Promise<void> {
    this.occupe.set(true);
    this.erreur.set('');
    const corps = { ...this.m, lienVisio: this.m.lienVisio || null, lieu: this.m.lieu || null };
    try {
      if (this.edition) await this.suivi.modifierReunion(this.edition.id, corps);
      else await this.suivi.planifierReunion(corps);
      this.ns.succes(this.edition ? 'Réunion modifiée' : 'Réunion planifiée', 'Le stagiaire a été notifié.');
      this.form.set(false);
      await this.charger();
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async annuler(r: Reunion): Promise<void> {
    if (!(await this.ns.confirmer('Annuler cette réunion ?', `« ${r.titre} » — le stagiaire sera notifié.`, { confirmer: 'Annuler la réunion', danger: true }))) return;
    try {
      await this.suivi.annulerReunion(r.id, '');
      this.ns.succes('Réunion annulée');
      await this.charger();
    } catch (e) {
      this.ns.erreur('Annulation impossible', ApiService.message(e));
    }
  }

  ouvrirCr(r: Reunion): void {
    this.crTexte = r.compteRendu ?? '';
    this.crReunion.set(r);
  }

  async enregistrerCr(r: Reunion): Promise<void> {
    this.occupe.set(true);
    try {
      await this.suivi.compteRendu(r.id, this.crTexte);
      this.ns.succes('Compte rendu enregistré');
      this.crReunion.set(null);
      await this.charger();
    } catch (e) {
      this.ns.erreur('Enregistrement impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }
}
