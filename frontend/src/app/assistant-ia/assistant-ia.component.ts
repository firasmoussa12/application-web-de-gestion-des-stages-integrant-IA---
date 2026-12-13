import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TableauAnalyses } from '../models/recommandation.model';
import { DataService } from '../services/data.service';
import { RecommandationsComponent } from '../recommandations/recommandations.component';
import { libelleStatut, niveauScore } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-assistant-ia',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink, RecommandationsComponent],
  templateUrl: './assistant-ia.component.html',
})
export class AssistantIaComponent implements OnInit {
  selectionId = signal<number | null>(null);
  tableau = signal<TableauAnalyses | null>(null);
  erreurTableau = signal('');
  recherche = signal('');

  constructor(public data: DataService, private route: ActivatedRoute, private router: Router) {}

  async ngOnInit(): Promise<void> {
    // Arrivée depuis le bouton « Analyse IA » de la liste : ?stagiaire=ID
    const id = Number(this.route.snapshot.queryParamMap.get('stagiaire'));
    if (id > 0) {
      this.selectionId.set(id);
    }
    await this.chargerTableau();
  }

  async chargerTableau(): Promise<void> {
    try {
      this.tableau.set(await this.data.tableauAnalyses());
      this.erreurTableau.set('');
    } catch (e) {
      this.erreurTableau.set(this.data.messageErreur(e, 'Impossible de charger les analyses.'));
    }
  }

  choisir(id: number | null): void {
    this.selectionId.set(id);
    this.router.navigate([], { queryParams: { stagiaire: id }, replaceUrl: true });
    if (id !== null) {
      setTimeout(() => document.getElementById('detail-analyse')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50);
    }
  }

  // Les demandes en attente d'abord, puis les acceptés (les refusés sont exclus)
  stagiaires = computed(() => {
    const ordre: Record<string, number> = { en_attente: 0, accepte: 1, refuse: 2 };
    return [...this.data.stagiaires()]
      .filter((s) => s.statut !== 'refuse')
      .sort((a, b) => ordre[a.statut] - ordre[b.statut] || a.nom.localeCompare(b.nom));
  });

  stagiaire = computed(() => {
    const id = this.selectionId();
    return id !== null ? this.data.getStagiaire(id) : undefined;
  });

  analysesFiltrees = computed(() => {
    const q = this.recherche().trim().toLowerCase();
    const liste = this.tableau()?.analyses ?? [];
    if (!q) return liste;
    return liste.filter((a) =>
      `${a.prenom} ${a.nom} ${a.domainePrincipal} ${a.competencesCles.join(' ')} ${a.meilleurSujetTitre ?? ''}`.toLowerCase().includes(q)
    );
  });

  // Stagiaires avec CV mais sans analyse
  sansAnalyse = computed(() => {
    const analyses = new Set((this.tableau()?.analyses ?? []).map((a) => a.stagiaireId));
    return this.stagiaires().filter((s) => !!s.cv && !analyses.has(s.id));
  });

  nbAvecCv = computed(() => this.stagiaires().filter((s) => !!s.cv).length);
  sujetsDisponibles = computed(() => this.data.getSujetsDisponibles());

  libelleStatut = libelleStatut;

  classeScore(score: number | null): string {
    return score === null ? '' : 's-' + niveauScore(score);
  }
}
