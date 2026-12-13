import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { Stagiaire, StatutStagiaire } from '../models/stagiaire.model';
import { correspond, initiales, libelleStatut, telechargerCsv } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

type Filtre = 'tous' | StatutStagiaire;

@Component({
  selector: 'app-stagiaires',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './stagiaires.component.html',
})
export class StagiairesComponent {
  data = inject(DataService);
  private router = inject(Router);
  private ns = inject(NotificationService);

  readonly filtresDispo: { cle: Filtre; libelle: string }[] = [
    { cle: 'tous', libelle: 'Tous' },
    { cle: 'en_attente', libelle: 'En attente' },
    { cle: 'accepte', libelle: 'Acceptés' },
    { cle: 'refuse', libelle: 'Refusés' },
  ];

  filtre = signal<Filtre>('tous');
  recherche = signal('');

  initiales = initiales;
  libelleStatut = libelleStatut;
  suivi = (_: number, s: Stagiaire) => s.id;

  stagiairesFiltres = computed(() => {
    const f = this.filtre();
    const q = this.recherche();
    return this.data
      .stagiaires()
      .filter((s) => f === 'tous' || s.statut === f)
      .filter((s) => correspond(q, s.nom, s.prenom, s.email, this.data.getFiliereNom(s.filiereId)))
      .sort((a, b) => a.nom.localeCompare(b.nom, 'fr') || a.prenom.localeCompare(b.prenom, 'fr'));
  });

  nb(statut: StatutStagiaire | 'tous'): number {
    return this.data.stagiaires().filter((s) => s.statut === statut).length;
  }

  exporter(): void {
    telechargerCsv('stagiaires.csv', [
      ['Prénom', 'Nom', 'Email', 'Filière', 'Statut', 'Encadreurs', 'Sujet', 'CV déposé'],
      ...this.stagiairesFiltres().map((s) => [
        s.prenom, s.nom, s.email, this.data.getFiliereNom(s.filiereId), libelleStatut(s.statut),
        this.data.getEncadreursByStagiaire(s.id).map((e) => `${e.prenom} ${e.nom}`).join(', '),
        this.data.getSujetsByStagiaire(s.id).map((sj) => sj.titre).join(', '),
        s.cv ? 'Oui' : 'Non',
      ]),
    ]);
  }

  async accepter(id: number): Promise<void> {
    try {
      await this.data.accepterStagiaire(id);
      this.ns.succes('Demande acceptée', 'Choisissez maintenant l\'encadreur et le sujet.');
      this.router.navigate(['/stagiaires', id, 'encadreurs']);
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    }
  }

  async refuser(id: number): Promise<void> {
    const ok = await this.ns.confirmer('Refuser cette demande ?', 'Le candidat ne pourra pas se connecter à son espace.', { confirmer: 'Refuser', danger: true });
    if (!ok) return;
    try {
      await this.data.refuserStagiaire(id);
      this.ns.info('Demande refusée');
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    }
  }

  async supprimer(id: number): Promise<void> {
    const s = this.data.getStagiaire(id);
    const ok = await this.ns.confirmer(
      `Supprimer ${s ? s.prenom + ' ' + s.nom : 'ce stagiaire'} ?`,
      'Son compte, ses fichiers (CV, livrables) et ses analyses IA seront définitivement supprimés.',
      { confirmer: 'Supprimer', danger: true }
    );
    if (!ok) return;
    try {
      await this.data.deleteStagiaire(id);
      this.ns.succes('Stagiaire supprimé');
    } catch (e) {
      this.ns.erreur('Suppression impossible', this.data.messageErreur(e));
    }
  }
}
