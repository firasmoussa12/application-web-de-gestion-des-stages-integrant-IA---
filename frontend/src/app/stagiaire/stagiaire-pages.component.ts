import { CommonModule } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { Evaluation, Livrable, Tache } from '../models/suivi.model';
import { Stagiaire } from '../models/stagiaire.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { SuiviService } from '../services/suivi.service';
import { EvaluationsComponent } from '../shared/evaluations.component';
import { LivrablesComponent } from '../shared/livrables.component';
import { ReunionsComponent } from '../shared/reunions.component';
import { TachesBoardComponent } from '../shared/taches-board.component';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

/** Mes tâches : Kanban (glisser vers « En attente de validation » = soumettre) et chronologie. */
@Component({
  selector: 'app-stagiaire-taches',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, TachesBoardComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header"><div><h1>Mes tâches</h1><p class="page-sub">Faites avancer vos tâches puis soumettez-les à votre encadreur pour validation.</p></div></div>
      <div class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <app-taches-board *ngIf="!chargement() && !erreur()" role="stagiaire" [taches]="taches()" [debut]="moi()?.dateDebutStage" [fin]="moi()?.dateFinStage" (change)="charger()"></app-taches-board>
    </div>
  `,
})
export class StagiaireTachesComponent implements OnInit {
  private suivi = inject(SuiviService);
  private auth = inject(AuthService);
  private data = inject(DataService);
  taches = signal<Tache[]>([]);
  chargement = signal(true);
  erreur = signal('');
  moi = signal<Stagiaire | undefined>(undefined);

  async ngOnInit(): Promise<void> {
    await this.data.ready();
    this.moi.set(this.data.getStagiaire(this.auth.currentStagiaireId()!));
    await this.charger();
  }

  async charger(): Promise<void> {
    try {
      this.taches.set(await this.suivi.taches(this.auth.currentStagiaireId()!));
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    } finally {
      this.chargement.set(false);
    }
  }
}

/** Mes livrables : dépôt de nouvelles versions, état de validation, retours de l'encadreur. */
@Component({
  selector: 'app-stagiaire-livrables',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, LivrablesComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header"><div><h1>Mes livrables</h1><p class="page-sub">Chaque dépôt crée une nouvelle version : l'historique complet est conservé et visible par votre encadreur.</p></div></div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <app-livrables *ngIf="!chargement()" role="stagiaire" [livrables]="livrables()" (change)="charger()"></app-livrables>
      <p class="field-hint mt">Rapport : PDF, DOCX ou DOC (10 Mo) · Projet : archive ZIP (40 Mo). Les fichiers sont vérifiés (type réel, signature) et stockés de façon privée.</p>
    </div>
  `,
})
export class StagiaireLivrablesComponent implements OnInit {
  private suivi = inject(SuiviService);
  private auth = inject(AuthService);
  livrables = signal<Livrable[]>([]);
  chargement = signal(true);
  async ngOnInit(): Promise<void> { await this.charger(); }
  async charger(): Promise<void> {
    try { this.livrables.set(await this.suivi.livrables(this.auth.currentStagiaireId()!)); } finally { this.chargement.set(false); }
  }
}

/** Mes évaluations publiées et fiches PDF. */
@Component({
  selector: 'app-stagiaire-evaluations',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, EvaluationsComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header"><div><h1>Mes évaluations</h1><p class="page-sub">Évaluations publiées par votre encadreur (8 critères notés sur 20).</p></div></div>
      <app-skeleton *ngIf="chargement()" variant="list" [count]="4"></app-skeleton>
      <app-evaluations *ngIf="!chargement()" role="stagiaire" [evaluations]="evaluations()"></app-evaluations>
    </div>
  `,
})
export class StagiaireEvaluationsComponent implements OnInit {
  private suivi = inject(SuiviService);
  private auth = inject(AuthService);
  evaluations = signal<Evaluation[]>([]);
  chargement = signal(true);
  async ngOnInit(): Promise<void> {
    try { this.evaluations.set(await this.suivi.evaluations(this.auth.currentStagiaireId()!)); } finally { this.chargement.set(false); }
  }
}

/** Calendrier : réunions et échéances des tâches. */
@Component({
  selector: 'app-stagiaire-reunions',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, ReunionsComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header"><div><h1>Réunions et échéances</h1><p class="page-sub">Vos réunions avec votre encadreur et les dates limites de vos tâches.</p></div></div>
      <app-reunions *ngIf="pret()" [echeances]="taches()" [debutStage]="moi()?.dateDebutStage" [finStage]="moi()?.dateFinStage"></app-reunions>
    </div>
  `,
})
export class StagiaireReunionsComponent implements OnInit {
  private suivi = inject(SuiviService);
  private auth = inject(AuthService);
  private data = inject(DataService);
  taches = signal<Tache[]>([]);
  moi = signal<Stagiaire | undefined>(undefined);
  pret = signal(false);
  async ngOnInit(): Promise<void> {
    await this.data.ready();
    this.moi.set(this.data.getStagiaire(this.auth.currentStagiaireId()!));
    try { this.taches.set(await this.suivi.taches(this.auth.currentStagiaireId()!)); } catch { /* sans échéances */ }
    this.pret.set(true);
  }
}
