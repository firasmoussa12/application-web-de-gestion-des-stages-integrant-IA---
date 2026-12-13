import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-sujet-form',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './sujet-form.component.html',
})
export class SujetFormComponent implements OnInit {
  id: number | null = null;
  titre = '';
  description = '';
  filiereId: number | null = null;
  objectifs = '';
  competences = '';
  recommandations = '';

  introuvable = false;
  soumis = false;
  enregistrement = false;
  errorMessage = '';

  get isEdition(): boolean { return this.id !== null; }

  constructor(
    public data: DataService,
    private route: ActivatedRoute,
    private router: Router,
    private ns: NotificationService
  ) {}

  async ngOnInit(): Promise<void> {
    await this.data.ready();
    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      const sujet = this.data.getSujet(Number(idParam));
      if (!sujet) {
        this.introuvable = true;
        return;
      }
      this.id = sujet.id;
      this.titre = sujet.titre;
      this.description = sujet.description ?? '';
      this.filiereId = sujet.filiereId;
      this.objectifs = sujet.objectifs ?? '';
      this.competences = (sujet.competencesRequises ?? []).join(', ');
      this.recommandations = sujet.recommandations ?? '';
    }
  }

  async onSubmit(): Promise<void> {
    if (this.enregistrement) return;
    this.soumis = true;
    this.errorMessage = '';
    if (!this.titre.trim()) {
      this.errorMessage = 'Merci de renseigner le titre du sujet.';
      return;
    }
    const sujet = {
      titre: this.titre.trim(),
      description: this.description.trim(),
      filiereId: this.filiereId,
      objectifs: this.objectifs.trim() || null,
      competencesRequises: this.competences.split(',').map((c) => c.trim()).filter(Boolean),
      recommandations: this.recommandations.trim() || null,
    };
    this.enregistrement = true;
    try {
      if (this.isEdition) {
        await this.data.updateSujet({ id: this.id!, ...sujet });
      } else {
        await this.data.addSujet(sujet);
      }
      this.ns.succes(this.isEdition ? 'Sujet modifié' : 'Sujet ajouté');
      this.router.navigate(['/sujets']);
    } catch (e) {
      this.errorMessage = this.data.messageErreur(e);
    } finally {
      this.enregistrement = false;
    }
  }
}
