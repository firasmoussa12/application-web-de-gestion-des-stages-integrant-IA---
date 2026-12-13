import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Encadreur, LienActivation } from '../models/encadreur.model';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { correspond } from '../shared/format';
import { ModalComponent } from '../shared/modal.component';
import { relatif } from '../shared/libelles';
import { IconComponent } from '../ui/icon.component';

/** Comptes encadreurs : état, charge de travail, activation, permissions. */
@Component({
  selector: 'app-encadreurs',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink, ModalComponent],
  templateUrl: './encadreurs.component.html',
})
export class EncadreursComponent {
  data = inject(DataService);
  private ns = inject(NotificationService);
  relatif = relatif;

  filtre = signal<'tous' | 'actif' | 'en_attente_activation' | 'desactive'>('tous');
  recherche = signal('');
  lien = signal<{ encadreur: Encadreur; activation: LienActivation } | null>(null);
  perms = signal<Encadreur | null>(null);
  p = { voirAnalyses: true, proposerSujets: true, capaciteMax: 6 };
  occupe = signal(false);

  liste = computed(() => {
    const f = this.filtre();
    const q = this.recherche();
    return this.data.encadreurs()
      .filter((e) => f === 'tous' || e.etatCompte === f)
      .filter((e) => correspond(q, e.nom, e.prenom, e.fonction, e.email, e.telephone, e.specialite));
  });

  compte(etat: string): number {
    return this.data.encadreurs().filter((e) => e.etatCompte === etat).length;
  }

  noms(e: Encadreur): string[] {
    return (e.stagiaireIds ?? []).map((id) => {
      const s = this.data.getStagiaire(id);
      return s ? `${s.prenom} ${s.nom}` : `#${id}`;
    });
  }

  charge(e: Encadreur): number {
    return Math.min(100, Math.round(((e.nbStagiaires ?? 0) / Math.max(1, e.capaciteMax ?? 1)) * 100));
  }

  async genererLien(e: Encadreur): Promise<void> {
    try {
      const activation = await this.data.lienActivation(e.id);
      this.lien.set({ encadreur: e, activation });
    } catch (err) {
      this.ns.erreur('Lien indisponible', this.data.messageErreur(err));
    }
  }

  async copier(texte: string): Promise<void> {
    try {
      await navigator.clipboard.writeText(texte);
      this.ns.succes('Lien copié dans le presse-papiers');
    } catch {
      this.ns.info('Copie impossible', 'Sélectionnez le lien puis copiez-le manuellement.');
    }
  }

  async basculer(e: Encadreur): Promise<void> {
    const desactiver = e.etatCompte === 'actif';
    const ok = await this.ns.confirmer(
      desactiver ? 'Désactiver ce compte ?' : 'Réactiver ce compte ?',
      desactiver ? `${e.prenom} ${e.nom} ne pourra plus se connecter (sa session en cours est immédiatement invalidée). Ses données sont conservées.` : `${e.prenom} ${e.nom} pourra de nouveau se connecter.`,
      { confirmer: desactiver ? 'Désactiver' : 'Réactiver', danger: desactiver }
    );
    if (!ok) return;
    try {
      await this.data.activerEncadreur(e.id, !desactiver);
      this.ns.succes(desactiver ? 'Compte désactivé' : 'Compte réactivé');
    } catch (err) {
      this.ns.erreur('Action impossible', this.data.messageErreur(err));
    }
  }

  ouvrirPermissions(e: Encadreur): void {
    this.p = { voirAnalyses: e.permissions?.voirAnalyses ?? true, proposerSujets: e.permissions?.proposerSujets ?? true, capaciteMax: e.capaciteMax ?? 6 };
    this.perms.set(e);
  }

  async enregistrerPermissions(e: Encadreur): Promise<void> {
    this.occupe.set(true);
    try {
      await this.data.permissionsEncadreur(e.id, this.p);
      this.ns.succes('Permissions enregistrées');
      this.perms.set(null);
    } catch (err) {
      this.ns.erreur('Enregistrement impossible', this.data.messageErreur(err));
    } finally {
      this.occupe.set(false);
    }
  }

  async supprimer(e: Encadreur): Promise<void> {
    const ok = await this.ns.confirmer('Supprimer cet encadreur ?', 'Son compte, ses affectations, ses réunions et ses messages seront supprimés. Préférez la désactivation pour conserver l\'historique.', { confirmer: 'Supprimer', danger: true });
    if (!ok) return;
    try {
      await this.data.deleteEncadreur(e.id);
      this.ns.succes('Encadreur supprimé');
    } catch (err) {
      this.ns.erreur('Suppression impossible', this.data.messageErreur(err));
    }
  }
}
