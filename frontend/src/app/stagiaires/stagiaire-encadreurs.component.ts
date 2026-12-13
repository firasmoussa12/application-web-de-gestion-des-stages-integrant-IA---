import { CommonModule } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { RecommandationsComponent } from '../recommandations/recommandations.component';
import { libelleStatut } from '../shared/format';
import { Affectation } from '../models/suivi.model';
import { STATUTS_STAGE, dateCourte } from '../shared/libelles';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-stagiaire-encadreurs',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink, RecommandationsComponent],
  templateUrl: './stagiaire-encadreurs.component.html',
})
export class StagiaireEncadreursComponent {
  data = inject(DataService);
  private ns = inject(NotificationService);
  private route = inject(ActivatedRoute);

  stagiaireId = Number(this.route.snapshot.paramMap.get('id'));
  encadreurASassigner: number | null = null;
  sujetASassigner: number | null = null;
  occupe = signal(false);
  libelleStatut = libelleStatut;
  dateCourte = dateCourte;
  statutsStage = Object.entries(STATUTS_STAGE).map(([cle, v]) => ({ cle, libelle: v.libelle }));

  stagiaire = computed(() => this.data.getStagiaire(this.stagiaireId));
  encadreurs = computed(() => this.data.getEncadreursByStagiaire(this.stagiaireId));
  encadreursDisponibles = computed(() => this.data.getEncadreursDisponibles().filter((e) => !(e.stagiaireIds ?? []).includes(this.stagiaireId)));
  historique = signal<Affectation[]>([]);
  stage = { dateDebutStage: '', dateFinStage: '', statutStage: 'non_demarre' };

  constructor() {
    this.data.ready().then(() => {
      const s = this.stagiaire();
      if (s) {
        this.stage = { dateDebutStage: s.dateDebutStage ?? '', dateFinStage: s.dateFinStage ?? '', statutStage: s.statutStage ?? 'non_demarre' };
      }
      this.chargerHistorique();
    });
  }

  async chargerHistorique(): Promise<void> {
    try {
      this.historique.set(await this.data.affectations({ stagiaireId: this.stagiaireId }));
    } catch { /* section facultative */ }
  }

  async enregistrerStage(): Promise<void> {
    await this.executer(
      () => this.data.modifierStage(this.stagiaireId, { dateDebutStage: this.stage.dateDebutStage || null, dateFinStage: this.stage.dateFinStage || null, statutStage: this.stage.statutStage }),
      'Informations du stage enregistrées', 'Enregistrement impossible'
    );
  }
  sujets = computed(() => this.data.getSujetsByStagiaire(this.stagiaireId));

  // Sujets libres de la filière du stagiaire (ou ouverts à toutes les filières)
  sujetsDisponibles = computed(() => {
    const s = this.stagiaire();
    return this.data.getSujetsDisponibles().filter((sj) => !s || sj.filiereId === null || sj.filiereId === s.filiereId);
  });

  /** Exécute une action en affichant une notification de succès ou d'erreur. */
  private async executer(action: () => Promise<void>, succes: string, echec: string): Promise<boolean> {
    this.occupe.set(true);
    try {
      await action();
      this.ns.succes(succes);
      return true;
    } catch (e) {
      this.ns.erreur(echec, this.data.messageErreur(e));
      return false;
    } finally {
      this.occupe.set(false);
    }
  }

  async assigner(): Promise<void> {
    const id = this.encadreurASassigner;
    if (id === null) return;
    if (await this.executer(() => this.data.assignerEncadreur(id, this.stagiaireId), 'Encadreur assigné', 'Assignation impossible')) {
      this.encadreurASassigner = null;
      this.chargerHistorique();
    }
  }

  async retirer(encadreurId: number): Promise<void> {
    if (await this.ns.confirmer('Retirer cet encadreur ?', "L'affectation sera terminée (elle reste visible dans l'historique) et l'encadreur perdra l'accès à ce stagiaire.", { confirmer: 'Retirer' })) {
      await this.executer(() => this.data.retirerEncadreur(encadreurId, this.stagiaireId), 'Encadreur retiré', 'Action impossible');
      this.chargerHistorique();
    }
  }

  async assignerSujet(): Promise<void> {
    const id = this.sujetASassigner;
    if (id === null) return;
    if (await this.executer(() => this.data.assignerSujet(id, this.stagiaireId), 'Sujet attribué', 'Attribution impossible')) {
      this.sujetASassigner = null;
    }
  }

  async retirerSujet(sujetId: number): Promise<void> {
    if (await this.ns.confirmer('Retirer ce sujet ?', 'Il redeviendra disponible pour un autre stagiaire.', { confirmer: 'Retirer' })) {
      await this.executer(() => this.data.retirerSujet(sujetId), 'Sujet retiré', 'Action impossible');
    }
  }
}
