import { CommonModule } from '@angular/common';
import { Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-filieres',
  standalone: true,
  imports: [IconComponent, CommonModule, RouterLink],
  templateUrl: './filieres.component.html',
})
export class FilieresComponent {
  data = inject(DataService);
  private ns = inject(NotificationService);

  nbSujets(filiereId: number): number {
    return this.data.sujets().filter((s) => s.filiereId === filiereId).length;
  }

  async supprimer(id: number): Promise<void> {
    const nb = this.data.nbStagiairesFiliere(id);
    if (nb > 0) {
      this.ns.erreur('Suppression impossible', `${nb} stagiaire(s) sont inscrits dans cette filière. Changez d'abord leur filière ou supprimez-les.`);
      return;
    }
    const ok = await this.ns.confirmer('Supprimer cette filière ?', 'Ses sujets resteront disponibles pour toutes les filières.', { confirmer: 'Supprimer', danger: true });
    if (!ok) return;
    try {
      await this.data.deleteFiliere(id);
      this.ns.succes('Filière supprimée');
    } catch (e) {
      this.ns.erreur('Suppression impossible', this.data.messageErreur(e));
    }
  }
}
