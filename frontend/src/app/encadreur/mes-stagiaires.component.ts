import { CommonModule } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../services/api.service';
import { DataService } from '../services/data.service';
import { SuiviService } from '../services/suivi.service';
import { correspond, telechargerCsv } from '../shared/format';
import { STATUTS_STAGE, dateCourte, relatif } from '../shared/libelles';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

type Ligne = Awaited<ReturnType<SuiviService['mesStagiaires']>>[number];

/** Liste des stagiaires affectés : recherche, filtres, accès aux fiches détaillées. */
@Component({
  selector: 'app-mes-stagiaires',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule, RouterLink, ProgressRingComponent],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div>
          <h1>Mes stagiaires</h1>
          <p class="page-sub">Seuls les stagiaires qui vous sont affectés par l'administrateur sont visibles.</p>
        </div>
        <div class="page-actions">
          <button type="button" class="btn-secondary" (click)="exporter()" [disabled]="!liste().length"><app-icon name="download"></app-icon> Exporter (CSV)</button>
        </div>
      </div>

      <section class="card">
        <div class="toolbar">
          <div class="search"><app-icon name="search"></app-icon><input [(ngModel)]="recherche" placeholder="Nom, email, sujet…" aria-label="Rechercher"></div>
          <div class="toolbar-filters">
            <select [(ngModel)]="filiere" aria-label="Filière"><option [ngValue]="0">Toutes les filières</option><option *ngFor="let f of data.filieres()" [ngValue]="f.id">{{ f.nom }} — {{ f.niveau }}</option></select>
            <select [(ngModel)]="statut" aria-label="Statut du stage"><option value="">Tous les statuts</option><option *ngFor="let s of statutsListe" [value]="s.cle">{{ s.libelle }}</option></select>
            <select [(ngModel)]="tri" aria-label="Trier"><option value="nom">Trier par nom</option><option value="progression">Par progression</option><option value="activite">Par dernière activité</option></select>
          </div>
        </div>

        <app-skeleton *ngIf="chargement()" variant="cards" [count]="3" class="pad"></app-skeleton>
        <div class="alert alert-error m" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</div>

        <div class="table-wrap" *ngIf="!chargement() && filtres().length">
          <table class="table">
            <thead><tr><th>Stagiaire</th><th>Filière</th><th>Sujet</th><th>Période</th><th>Statut</th><th>Avancement</th><th>Dernière activité</th><th class="col-actions">Documents</th></tr></thead>
            <tbody>
              <tr *ngFor="let s of filtres()" class="row-link" [routerLink]="['/encadreur/stagiaires', s.id]" tabindex="0" (keydown.enter)="$event.preventDefault()">
                <td><div class="cell-user"><span class="avatar">{{ (s.prenom[0] + s.nom[0]) }}</span><div><b>{{ s.prenom }} {{ s.nom }}</b><small>{{ s.email }}</small></div></div></td>
                <td>{{ s.filiereNom }}<br><small class="muted">{{ s.niveau }}</small></td>
                <td class="cell-clip">{{ s.sujet?.titre || '—' }}</td>
                <td class="nowrap small">{{ dateCourte(s.dateDebutStage) }}<br>{{ dateCourte(s.dateFinStage) }}</td>
                <td><span class="badge" [ngClass]="stages[s.statutStage || 'non_demarre'].badge">{{ stages[s.statutStage || 'non_demarre'].libelle }}</span></td>
                <td><div class="progress-cell"><app-progress-ring [valeur]="s.progression?.pourcentage ?? 0" [vide]="!!s.progression?.aucuneTache" [taille]="40"></app-progress-ring>
                  <small class="muted">{{ s.progression?.terminees }}/{{ s.progression?.total }}<span class="text-danger" *ngIf="s.progression?.enRetard"> · {{ s.progression?.enRetard }} en retard</span></small></div></td>
                <td class="small">{{ s.derniereActivite ? relatif(s.derniereActivite) : 'Jamais connecté' }}</td>
                <td class="col-actions" (click)="$event.stopPropagation()">
                  <div class="table-actions">
                    <a *ngIf="s.cv" class="btn-icon" [href]="data.fichierUrl(s.id, 'cv')" target="_blank" rel="noopener" title="CV" aria-label="CV"><app-icon name="file-user"></app-icon></a>
                    <a *ngIf="s.rapport" class="btn-icon" [href]="data.fichierUrl(s.id, 'rapport')" target="_blank" rel="noopener" title="Rapport" aria-label="Rapport"><app-icon name="file-text"></app-icon></a>
                    <a *ngIf="s.projetZip" class="btn-icon" [href]="data.fichierUrl(s.id, 'projet', true)" title="Projet ZIP" aria-label="Projet ZIP"><app-icon name="file-archive"></app-icon></a>
                    <span class="badge badge-warning" *ngIf="s.livrablesEnAttente">{{ s.livrablesEnAttente }} à valider</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="empty-state" *ngIf="!chargement() && !filtres().length">
          <app-icon name="users"></app-icon>{{ liste().length ? 'Aucun stagiaire ne correspond aux filtres.' : 'Aucun stagiaire ne vous est encore affecté.' }}
        </div>
      </section>
    </div>
  `,
})
export class MesStagiairesComponent implements OnInit {
  data = inject(DataService);
  private suivi = inject(SuiviService);
  liste = signal<Ligne[]>([]);
  chargement = signal(true);
  erreur = signal('');
  recherche = '';
  filiere = 0;
  statut = '';
  tri: 'nom' | 'progression' | 'activite' = 'nom';
  stages = STATUTS_STAGE;
  statutsListe = Object.entries(STATUTS_STAGE).map(([cle, v]) => ({ cle, libelle: v.libelle }));
  dateCourte = dateCourte;
  relatif = relatif;

  async ngOnInit(): Promise<void> {
    try {
      this.liste.set(await this.suivi.mesStagiaires());
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    } finally {
      this.chargement.set(false);
    }
  }

  filtres(): Ligne[] {
    const l = this.liste().filter((s) =>
      correspond(this.recherche, s.nom, s.prenom, s.email, s.sujet?.titre) &&
      (!this.filiere || s.filiereId === this.filiere) &&
      (!this.statut || s.statutStage === this.statut)
    );
    return l.sort((a, b) => this.tri === 'progression'
      ? (b.progression?.pourcentage ?? 0) - (a.progression?.pourcentage ?? 0)
      : this.tri === 'activite' ? (b.derniereActivite ?? '').localeCompare(a.derniereActivite ?? '')
      : (a.nom + a.prenom).localeCompare(b.nom + b.prenom));
  }

  exporter(): void {
    telechargerCsv('mes-stagiaires.csv', [
      ['Prénom', 'Nom', 'Email', 'Filière', 'Sujet', 'Début', 'Fin', 'Statut', 'Avancement (%)', 'Tâches validées', 'Tâches'],
      ...this.filtres().map((s) => [s.prenom, s.nom, s.email, s.filiereNom ?? '', s.sujet?.titre ?? '', s.dateDebutStage ?? '', s.dateFinStage ?? '',
        this.stages[s.statutStage ?? 'non_demarre'].libelle, String(s.progression?.pourcentage ?? 0), String(s.progression?.terminees ?? 0), String(s.progression?.total ?? 0)]),
    ]);
  }
}
