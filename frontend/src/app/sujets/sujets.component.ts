import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { correspond } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-sujets',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './sujets.component.html',
})
export class SujetsComponent {
  data = inject(DataService);
  private ns = inject(NotificationService);

  filtre = signal<'tous' | 'libres' | 'attribues' | 'proposes'>('tous');
  refus = signal<number | null>(null);
  motif = '';
  recherche = signal('');

  liste = computed(() => {
    const f = this.filtre();
    const q = this.recherche();
    return this.data
      .sujets()
      .filter((s) => f === 'tous'
        || (f === 'proposes' ? s.statutValidation === 'propose'
        : (s.statutValidation ?? 'approuve') === 'approuve' && (f === 'libres') === (s.stagiaireId === null)))
      .filter((s) => correspond(q, s.titre, s.description, s.filiereId !== null ? this.data.getFiliereNom(s.filiereId) : 'toutes'));
  });

  nbProposes = computed(() => this.data.sujets().filter((s) => s.statutValidation === 'propose').length);

  async approuver(id: number): Promise<void> {
    try {
      await this.data.validerSujet(id, 'approuve');
      this.ns.succes('Sujet approuvé', "Il est désormais disponible pour l'attribution et les recommandations.");
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    }
  }

  async refuser(id: number): Promise<void> {
    if (!this.motif.trim()) return;
    try {
      await this.data.validerSujet(id, 'refuse', this.motif.trim());
      this.ns.succes('Sujet refusé', "L'encadreur a été notifié.");
      this.refus.set(null);
      this.motif = '';
    } catch (e) {
      this.ns.erreur('Action impossible', this.data.messageErreur(e));
    }
  }

  nomStagiaire(stagiaireId: number | null): string {
    const s = stagiaireId !== null ? this.data.getStagiaire(stagiaireId) : undefined;
    return s ? `${s.prenom} ${s.nom}` : '—';
  }

  async supprimer(id: number): Promise<void> {
    const sujet = this.data.getSujet(id);
    const ok = await this.ns.confirmer(
      'Supprimer ce sujet ?',
      sujet?.stagiaireId !== null && sujet?.stagiaireId !== undefined
        ? 'Ce sujet est attribué à un stagiaire : il lui sera retiré. Il ne pourra plus être recommandé.'
        : 'Le sujet ne pourra plus être recommandé ni attribué.',
      { confirmer: 'Supprimer', danger: true }
    );
    if (!ok) return;
    try {
      await this.data.deleteSujet(id);
      this.ns.succes('Sujet supprimé');
    } catch (e) {
      this.ns.erreur('Suppression impossible', this.data.messageErreur(e));
    }
  }
}
