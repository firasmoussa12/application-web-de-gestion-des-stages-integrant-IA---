import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { initiales, libelleStatut } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-inscriptions-admin',
  standalone: true,
  imports: [IconComponent, CommonModule, RouterLink],
  templateUrl: './inscriptions-admin.component.html',
})
export class InscriptionsAdminComponent {
  data = inject(DataService);
  private router = inject(Router);
  private ns = inject(NotificationService);

  initiales = initiales;
  libelleStatut = libelleStatut;
  enCours = signal<number | null>(null);

  attente = computed(() => this.data.stagiaires().filter((s) => s.statut === 'en_attente').sort((a, b) => a.id - b.id));
  traitees = computed(() => this.data.stagiaires().filter((s) => s.statut !== 'en_attente').sort((a, b) => b.id - a.id));

  async accepter(id: number): Promise<void> {
    this.enCours.set(id);
    try {
      await this.data.accepterStagiaire(id);
      this.ns.succes('Demande acceptée', 'Choisissez maintenant l\'encadreur et le sujet.');
      this.router.navigate(['/stagiaires', id, 'encadreurs']);
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    } finally {
      this.enCours.set(null);
    }
  }

  async refuser(id: number): Promise<void> {
    if (!(await this.ns.confirmer('Refuser cette demande ?', 'Le candidat ne pourra pas se connecter à son espace.', { confirmer: 'Refuser', danger: true }))) return;
    this.enCours.set(id);
    try {
      await this.data.refuserStagiaire(id);
      this.ns.info('Demande refusée');
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    } finally {
      this.enCours.set(null);
    }
  }
}
