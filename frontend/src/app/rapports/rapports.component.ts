import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { DataService } from '../services/data.service';
import { initiales, telechargerCsv } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

type Filtre = 'tous' | 'complet' | 'incomplet';

@Component({
  selector: 'app-rapports',
  standalone: true,
  imports: [IconComponent, CommonModule],
  templateUrl: './rapports.component.html',
})
export class RapportsComponent {
  data = inject(DataService);
  initiales = initiales;

  filtre = signal<Filtre>('tous');
  acceptes = computed(() => this.data.stagiaires().filter((s) => s.statut === 'accepte'));
  nbProjets = computed(() => this.acceptes().filter((s) => !!s.projetZip).length);
  nbRapports = computed(() => this.acceptes().filter((s) => !!s.rapport).length);
  nbComplets = computed(() => this.acceptes().filter((s) => !!s.projetZip && !!s.rapport).length);

  liste = computed(() => {
    const f = this.filtre();
    return this.acceptes().filter((s) => f === 'tous' || (f === 'complet') === (!!s.projetZip && !!s.rapport));
  });

  pct(n: number): number {
    const t = this.acceptes().length;
    return t ? Math.round((n / t) * 100) : 0;
  }

  exporter(): void {
    const oui = (v: unknown) => (v ? 'Oui' : 'Non');
    telechargerCsv('livrables-stages.csv', [
      ['Prénom', 'Nom', 'Email', 'Filière', 'Rapport déposé', 'Projet déposé', 'CV déposé'],
      ...this.acceptes().map((s) => [s.prenom, s.nom, s.email, this.data.getFiliereNom(s.filiereId), oui(s.rapport), oui(s.projetZip), oui(s.cv)]),
    ]);
  }
}
