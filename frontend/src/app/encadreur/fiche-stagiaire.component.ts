import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { CompetencesStagiaire, FicheStagiaire } from '../models/suivi.model';
import { Sujet, SujetEtape } from '../models/sujet.model';
import { ApiService } from '../services/api.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { ActivitesComponent } from '../shared/activites.component';
import { EvaluationsComponent } from '../shared/evaluations.component';
import { LivrablesComponent } from '../shared/livrables.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { ReunionsComponent } from '../shared/reunions.component';
import { TachesBoardComponent } from '../shared/taches-board.component';
import { STATUTS_STAGE, dateCourte, relatif } from '../shared/libelles';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

type Onglet = 'apercu' | 'taches' | 'livrables' | 'evaluations' | 'sujet' | 'competences' | 'reunions' | 'activite';

/** Fiche détaillée d'un stagiaire affecté (espace encadreur). */
@Component({
  selector: 'app-fiche-stagiaire',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, ProgressRingComponent, TachesBoardComponent, LivrablesComponent, EvaluationsComponent, ReunionsComponent, ActivitesComponent],
  template: `
    <div class="page page-wide">
      <nav class="breadcrumb"><a routerLink="/encadreur/stagiaires">Mes stagiaires</a><app-icon name="chevron-right"></app-icon><span>{{ f()?.stagiaire?.prenom }} {{ f()?.stagiaire?.nom }}</span></nav>

      <div class="alert alert-error" *ngIf="erreur()"><app-icon name="shield-alert"></app-icon> {{ erreur() }}</div>
      <app-skeleton *ngIf="!f() && !erreur()" variant="page"></app-skeleton>

      <ng-container *ngIf="f() as f">
        <section class="profile-head">
          <span class="avatar avatar-xl">{{ f.stagiaire.prenom[0] }}{{ f.stagiaire.nom[0] }}</span>
          <div class="ph-main">
            <h1>{{ f.stagiaire.prenom }} {{ f.stagiaire.nom }}</h1>
            <div class="meta">
              <span><app-icon name="mail"></app-icon> <a [href]="'mailto:' + f.stagiaire.email">{{ f.stagiaire.email }}</a></span>
              <span *ngIf="f.stagiaire.telephone"><app-icon name="phone"></app-icon> {{ f.stagiaire.telephone }}</span>
              <span><app-icon name="graduation-cap"></app-icon> {{ f.stagiaire.filiereNom }} · {{ f.stagiaire.niveau }}</span>
              <span><app-icon name="calendar-range"></app-icon> {{ dateCourte(f.stagiaire.dateDebutStage) }} → {{ dateCourte(f.stagiaire.dateFinStage) }}</span>
              <span><app-icon name="history"></app-icon> {{ f.stagiaire.derniereActivite ? 'Actif ' + relatif(f.stagiaire.derniereActivite) : 'Jamais connecté' }}</span>
            </div>
            <div class="ph-tags">
              <span class="badge" [ngClass]="stages[f.stagiaire.statutStage || 'non_demarre'].badge">Stage {{ stages[f.stagiaire.statutStage || 'non_demarre'].libelle | lowercase }}</span>
              <span class="badge badge-info no-dot" *ngFor="let c of f.coEncadreurs">Co-encadré par {{ c.prenom }} {{ c.nom }}</span>
            </div>
          </div>
          <div class="ph-side">
            <app-progress-ring [valeur]="f.stagiaire.progression?.pourcentage ?? 0" [vide]="!!f.stagiaire.progression?.aucuneTache" [taille]="92"></app-progress-ring>
            <div class="ph-actions">
              <a class="btn-secondary btn-sm" [routerLink]="['/encadreur/messages']" [queryParams]="{ role: 'stagiaire', id: f.stagiaire.id }"><app-icon name="message-circle-more"></app-icon> Message</a>
              <a class="btn-secondary btn-sm" *ngIf="f.stagiaire.cv" [href]="data.fichierUrl(f.stagiaire.id, 'cv')" target="_blank" rel="noopener"><app-icon name="file-user"></app-icon> CV</a>
            </div>
          </div>
        </section>

        <nav class="tabs" role="tablist">
          <button type="button" role="tab" *ngFor="let o of onglets" [class.active]="onglet() === o.cle" [attr.aria-selected]="onglet() === o.cle" (click)="onglet.set(o.cle)">
            <app-icon [name]="o.icone"></app-icon> {{ o.libelle }}<b class="count" *ngIf="o.compteur && o.compteur(f)">{{ o.compteur(f) }}</b>
          </button>
        </nav>

        <!-- Aperçu -->
        <div *ngIf="onglet() === 'apercu'" class="grid-main-side">
          <div class="stack">
            <section class="card" *ngFor="let s of f.sujets">
              <div class="card-header"><h2><app-icon name="book-open"></app-icon> {{ s.titre }}</h2></div>
              <div class="card-body stack-sm">
                <p class="pre">{{ s.description }}</p>
                <div *ngIf="s.objectifs"><h5>Objectifs</h5><p class="pre">{{ s.objectifs }}</p></div>
                <div *ngIf="s.competencesRequises?.length"><h5>Compétences attendues</h5><div class="chips"><span class="chip" *ngFor="let c of s.competencesRequises">{{ c }}</span></div></div>
                <div *ngIf="s.etapes?.length">
                  <h5>Étapes de réalisation</h5>
                  <ol class="steps-v">
                    <li *ngFor="let e of s.etapes" [class.done]="(f.progressionParEtape[e.id!]?.pourcentage ?? 0) === 100">
                      <b>{{ e.titre }}</b>
                      <span class="muted small" *ngIf="f.progressionParEtape[e.id!] as p"> · {{ p.terminees }}/{{ p.total }} tâche(s) validée(s)</span>
                      <p class="small muted" *ngIf="e.description">{{ e.description }}</p>
                    </li>
                  </ol>
                </div>
              </div>
            </section>
            <div class="empty-state card" *ngIf="!f.sujets.length"><app-icon name="book-x"></app-icon>Aucun sujet attribué : l'affectation définitive est faite par l'administrateur.</div>
          </div>
          <aside class="stack">
            <section class="card">
              <div class="card-header"><h3><app-icon name="folder"></app-icon> Documents</h3></div>
              <div class="card-body doc-list">
                <a [class.disabled]="!f.stagiaire.cv" [href]="f.stagiaire.cv ? data.fichierUrl(f.stagiaire.id, 'cv') : null" target="_blank" rel="noopener"><app-icon name="file-user"></app-icon> CV <span class="badge" [ngClass]="f.stagiaire.cv ? 'badge-success' : ''">{{ f.stagiaire.cv ? 'Disponible' : 'Absent' }}</span></a>
                <a [class.disabled]="!f.stagiaire.rapport" [href]="f.stagiaire.rapport ? data.fichierUrl(f.stagiaire.id, 'rapport') : null" target="_blank" rel="noopener"><app-icon name="file-text"></app-icon> Rapport de stage <span class="badge" [ngClass]="f.stagiaire.rapport ? 'badge-success' : ''">{{ f.stagiaire.rapport ? 'Déposé' : 'Non déposé' }}</span></a>
                <a [class.disabled]="!f.stagiaire.projetZip" [href]="f.stagiaire.projetZip ? data.fichierUrl(f.stagiaire.id, 'projet', true) : null"><app-icon name="file-archive"></app-icon> Projet ZIP <span class="badge" [ngClass]="f.stagiaire.projetZip ? 'badge-success' : ''">{{ f.stagiaire.projetZip ? 'Déposé' : 'Non déposé' }}</span></a>
              </div>
            </section>
            <section class="card">
              <div class="card-header"><h3><app-icon name="award"></app-icon> Dernière évaluation</h3></div>
              <div class="card-body" *ngIf="f.evaluations[0] as e; else pasEval">
                <div class="big-note">{{ e.noteGlobale | number: '1.0-2' : 'fr-FR' }}<small>/20</small></div>
                <p class="muted small">{{ e.type === 'finale' ? 'Finale' : 'Intermédiaire' }} · {{ dateCourte(e.creeLe) }} · {{ e.publiee ? 'publiée' : 'brouillon' }}</p>
              </div>
              <ng-template #pasEval><div class="card-body"><p class="muted small">Aucune évaluation.</p></div></ng-template>
            </section>
            <section class="card">
              <div class="card-header"><h3><app-icon name="activity"></app-icon> Activité récente</h3></div>
              <div class="card-body"><app-activites [activites]="f.activites.slice(0, 6)"></app-activites></div>
            </section>
          </aside>
        </div>

        <app-taches-board *ngIf="onglet() === 'taches'" role="encadreur" [taches]="f.taches" [stagiaireId]="f.stagiaire.id"
                          [stagiaireNom]="f.stagiaire.prenom + ' ' + f.stagiaire.nom" [etapes]="etapes()"
                          [debut]="f.stagiaire.dateDebutStage" [fin]="f.stagiaire.dateFinStage" (change)="charger()"></app-taches-board>

        <app-livrables *ngIf="onglet() === 'livrables'" role="encadreur" [livrables]="f.livrables" (change)="charger()"></app-livrables>

        <app-evaluations *ngIf="onglet() === 'evaluations'" role="encadreur" [evaluations]="f.evaluations" [stagiaireId]="f.stagiaire.id"
                         [stagiaireNom]="f.stagiaire.prenom + ' ' + f.stagiaire.nom" (change)="charger()"></app-evaluations>

        <!-- Sujet : étapes et pédagogie -->
        <div *ngIf="onglet() === 'sujet'">
          <div class="empty-state card" *ngIf="!f.sujets.length"><app-icon name="book-x"></app-icon>Aucun sujet attribué à ce stagiaire.</div>
          <div class="grid-2" *ngIf="sujetEdite as s">
            <section class="card">
              <div class="card-header"><h2><app-icon name="target"></app-icon> Objectifs et recommandations</h2></div>
              <div class="card-body form">
                <div class="field"><label for="p-obj">Objectifs du stage</label><textarea id="p-obj" rows="4" [(ngModel)]="pedago.objectifs" maxlength="5000"></textarea></div>
                <div class="field"><label for="p-comp">Compétences attendues <span class="opt">(une par ligne)</span></label><textarea id="p-comp" rows="4" [(ngModel)]="pedago.competences" maxlength="3000"></textarea></div>
                <div class="field"><label for="p-reco">Recommandations pédagogiques</label><textarea id="p-reco" rows="4" [(ngModel)]="pedago.recommandations" maxlength="5000"></textarea></div>
                <div class="form-actions"><button type="button" class="btn" (click)="enregistrerPedago(s)" [disabled]="occupe()"><app-icon name="check"></app-icon> Enregistrer</button></div>
              </div>
            </section>
            <section class="card">
              <div class="card-header"><h2><app-icon name="signpost"></app-icon> Étapes de réalisation</h2></div>
              <div class="card-body">
                <ol class="etapes-edit">
                  <li *ngFor="let e of etapesEdit; let i = index">
                    <span class="etape-num">{{ i + 1 }}</span>
                    <div class="etape-fields">
                      <input [(ngModel)]="e.titre" [name]="'et' + i" maxlength="200" placeholder="Titre de l'étape" [attr.aria-label]="'Titre de l\\'étape ' + (i + 1)">
                      <input [(ngModel)]="e.description" [name]="'ed' + i" maxlength="2000" placeholder="Description (facultatif)" aria-label="Description">
                    </div>
                    <div class="etape-btns">
                      <button type="button" class="btn-icon" (click)="monter(i)" [disabled]="i === 0" aria-label="Monter"><app-icon name="arrow-up"></app-icon></button>
                      <button type="button" class="btn-icon danger" (click)="etapesEdit.splice(i, 1)" aria-label="Supprimer l'étape"><app-icon name="trash-2"></app-icon></button>
                    </div>
                  </li>
                </ol>
                <div class="form-actions">
                  <button type="button" class="btn-secondary btn-sm" (click)="etapesEdit.push({ titre: '', description: '' })"><app-icon name="plus"></app-icon> Ajouter une étape</button>
                  <button type="button" class="btn btn-sm" (click)="enregistrerEtapes(s)" [disabled]="occupe() || etapesInvalides()"><app-icon name="check"></app-icon> Enregistrer les étapes</button>
                </div>
              </div>
            </section>
          </div>
        </div>

        <!-- Compétences (analyse du CV par Gemini ; anciennes analyses CNN conservées) -->
        <div *ngIf="onglet() === 'competences'">
          <div class="alert alert-warn" *ngIf="!f.permissions.voirAnalyses"><app-icon name="lock"></app-icon> L'administrateur n'a pas autorisé la consultation des analyses de CV pour votre compte.</div>
          <ng-container *ngIf="f.permissions.voirAnalyses">
            <div class="skeleton-list" *ngIf="!competences()"><div class="skeleton"></div></div>
            <ng-container *ngIf="competences() as c">
              <div class="empty-state card" *ngIf="!c.analyseDisponible"><app-icon name="cpu"></app-icon>Aucune analyse du CV n'a encore été réalisée pour ce stagiaire.<p>L'analyse est lancée par le stagiaire ou l'administrateur ; aucun résultat n'est estimé à sa place.</p></div>
              <div class="grid-2" *ngIf="c.analyse as a">
                <section class="card">
                  <div class="card-header"><h2><app-icon name="cpu"></app-icon> Analyse du CV</h2><span class="muted small">{{ dateCourte(a.date) }}</span></div>
                  <div class="card-body stack-sm">
                    <div class="alert alert-warn" *ngIf="a.cvModifieDepuis"><app-icon name="triangle-alert"></app-icon> Le CV a été remplacé depuis cette analyse.</div>
                    <p class="muted small" *ngIf="a.moteur === 'gemini'">Analyse réalisée par Google Gemini{{ a.statut === 'verification_requise' ? ' — profil à vérifier' : '' }}.</p>
                    <p *ngIf="a.cnn?.entraine">Classe prédite par l'ancien modèle CNN : <b>{{ a.cnn.libellePredit }}</b> ({{ (a.cnn.confiance * 100) | number: '1.0-0' }} % — {{ a.cnn.fiable ? 'fiable' : 'à vérifier' }})</p>
                    <p class="muted small" *ngIf="a.cnn && !a.cnn.entraine">Analyse historique : l'ancien modèle CNN n'était pas entraîné : seules les compétences extraites du texte sont disponibles.</p>
                    <h5>Compétences extraites du CV ({{ a.competencesExtraites.length || a.competencesHistoriques.length }})</h5>
                    <div class="chips"><span class="chip" *ngFor="let k of a.competencesExtraites">{{ k.nom }}</span><span class="chip" *ngFor="let k of a.competencesHistoriques">{{ k.nom }}</span></div>
                  </div>
                </section>
                <section class="card">
                  <div class="card-header"><h2><app-icon name="blend"></app-icon> Adéquation au sujet</h2></div>
                  <div class="card-body stack-sm">
                    <p *ngIf="c.sujet"><b>{{ c.sujet.titre }}</b></p>
                    <ng-container *ngIf="c.comparaison as cmp; else pasCmp">
                      <p class="muted small">{{ libelleSourceComparaison(cmp.source, cmp.score) }}</p>
                      <h5 class="ok"><app-icon name="circle-check"></app-icon> Compétences communes ({{ cmp.communes.length }})</h5>
                      <div class="chips"><span class="chip chip-ok" *ngFor="let k of cmp.communes">{{ k }}</span><span class="muted small" *ngIf="!cmp.communes.length">Aucune</span></div>
                      <h5 class="text-warning"><app-icon name="circle-arrow-up"></app-icon> Compétences à développer ({{ cmp.aDevelopper.length }})</h5>
                      <div class="chips"><span class="chip chip-warn" *ngFor="let k of cmp.aDevelopper">{{ k }}</span><span class="muted small" *ngIf="!cmp.aDevelopper.length">Aucune</span></div>
                    </ng-container>
                    <ng-template #pasCmp><p class="muted small">{{ c.sujet ? 'Pas de comparaison possible : renseignez les compétences attendues du sujet (onglet « Sujet & étapes »).' : 'Aucun sujet attribué.' }}</p></ng-template>
                  </div>
                </section>
              </div>
            </ng-container>
          </ng-container>
        </div>

        <app-reunions *ngIf="onglet() === 'reunions'" [stagiaireId]="f.stagiaire.id" [stagiaires]="[f.stagiaire]" [echeances]="f.taches"
                      [debutStage]="f.stagiaire.dateDebutStage" [finStage]="f.stagiaire.dateFinStage"></app-reunions>

        <section class="card" *ngIf="onglet() === 'activite'">
          <div class="card-header"><h2><app-icon name="history"></app-icon> Historique des activités</h2></div>
          <div class="card-body"><app-activites [activites]="f.activites"></app-activites></div>
        </section>
      </ng-container>
    </div>
  `,
})
export class FicheStagiaireComponent implements OnInit {
  data = inject(DataService);
  private suivi = inject(SuiviService);
  private route = inject(ActivatedRoute);
  private ns = inject(NotificationService);

  id = Number(this.route.snapshot.paramMap.get('id'));
  f = signal<FicheStagiaire | null>(null);
  competences = signal<CompetencesStagiaire | null>(null);
  erreur = signal('');
  occupe = signal(false);
  onglet = signal<Onglet>((this.route.snapshot.queryParamMap.get('onglet') as Onglet) || 'apercu');
  stages = STATUTS_STAGE;
  dateCourte = dateCourte;

  /** Origine de la comparaison des compétences avec le sujet attribué. */
  libelleSourceComparaison(source: string, score: number | null): string {
    const suffixe = score !== null ? ` — score ${score}/100` : '';
    if (source === 'recommandation_gemini') {
      return 'Résultat calculé par Gemini lors de la recommandation' + suffixe;
    }
    if (source === 'recommandation_cnn') {
      return "Résultat calculé par l'ancien modèle CNN (analyse historique)" + suffixe;
    }
    return 'Comparaison des compétences extraites avec les compétences attendues du sujet';
  }
  relatif = relatif;
  sujetEdite: Sujet | null = null;
  pedago = { objectifs: '', competences: '', recommandations: '' };
  etapesEdit: SujetEtape[] = [];

  onglets: { cle: Onglet; libelle: string; icone: string; compteur?: (f: FicheStagiaire) => number }[] = [
    { cle: 'apercu', libelle: 'Aperçu', icone: 'id-card' },
    { cle: 'taches', libelle: 'Tâches', icone: 'kanban', compteur: (f) => f.taches.filter((t) => t.statut === 'en_attente_validation').length },
    { cle: 'livrables', libelle: 'Livrables', icone: 'folder-check', compteur: (f) => f.livrables.filter((l) => l.statut === 'depose').length },
    { cle: 'evaluations', libelle: 'Évaluations', icone: 'award' },
    { cle: 'sujet', libelle: 'Sujet & étapes', icone: 'signpost' },
    { cle: 'competences', libelle: 'Compétences IA', icone: 'cpu' },
    { cle: 'reunions', libelle: 'Réunions', icone: 'calendar-days' },
    { cle: 'activite', libelle: 'Activité', icone: 'history' },
  ];

  etapes = computed(() => (this.f()?.sujets ?? []).flatMap((s) => s.etapes ?? []));

  async ngOnInit(): Promise<void> {
    await this.charger();
  }

  async charger(): Promise<void> {
    try {
      const f = await this.suivi.ficheStagiaire(this.id);
      this.f.set(f);
      this.sujetEdite = f.sujets[0] ?? null;
      if (this.sujetEdite) {
        this.pedago = {
          objectifs: this.sujetEdite.objectifs ?? '',
          competences: (this.sujetEdite.competencesRequises ?? []).join('\n'),
          recommandations: this.sujetEdite.recommandations ?? '',
        };
        this.etapesEdit = (this.sujetEdite.etapes ?? []).map((e) => ({ ...e, description: e.description ?? '' }));
      }
      if (f.permissions.voirAnalyses && !this.competences()) {
        this.suivi.competences(this.id).then((c) => this.competences.set(c)).catch(() => this.competences.set(null));
      }
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    }
  }

  etapesInvalides(): boolean {
    return this.etapesEdit.some((e) => !e.titre.trim());
  }

  monter(i: number): void {
    [this.etapesEdit[i - 1], this.etapesEdit[i]] = [this.etapesEdit[i], this.etapesEdit[i - 1]];
  }

  async enregistrerEtapes(s: Sujet): Promise<void> {
    this.occupe.set(true);
    try {
      await this.suivi.enregistrerEtapes(s.id, this.etapesEdit);
      this.ns.succes('Étapes enregistrées', 'Le stagiaire a été notifié.');
      await this.charger();
    } catch (e) {
      this.ns.erreur('Enregistrement impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }

  async enregistrerPedago(s: Sujet): Promise<void> {
    this.occupe.set(true);
    try {
      await this.suivi.enregistrerPedagogie(s.id, {
        objectifs: this.pedago.objectifs || null,
        competencesRequises: this.pedago.competences.split('\n').map((c) => c.trim()).filter(Boolean),
        recommandations: this.pedago.recommandations || null,
      });
      this.ns.succes('Informations pédagogiques enregistrées');
      this.competences.set(null);
      await this.charger();
    } catch (e) {
      this.ns.erreur('Enregistrement impossible', ApiService.message(e));
    } finally {
      this.occupe.set(false);
    }
  }
}
