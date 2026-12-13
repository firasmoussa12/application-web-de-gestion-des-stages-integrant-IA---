import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-filiere-form',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './filiere-form.component.html',
})
export class FiliereFormComponent implements OnInit {
  id: number | null = null;
  nom = '';
  niveau = '';
  niveaux = ['1ère année', '2ème année', '3ème année', 'Master 1', 'Master 2'];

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
      const filiere = this.data.getFiliere(Number(idParam));
      if (!filiere) {
        this.introuvable = true;
        return;
      }
      this.id = filiere.id;
      this.nom = filiere.nom;
      this.niveau = filiere.niveau;
      // Niveau existant absent de la liste (ancienne donnée) : on l'ajoute
      if (!this.niveaux.includes(filiere.niveau)) {
        this.niveaux = [...this.niveaux, filiere.niveau];
      }
    }
  }

  async onSubmit(): Promise<void> {
    if (this.enregistrement) return;
    this.soumis = true;
    this.errorMessage = '';
    if (!this.nom.trim() || !this.niveau) {
      this.errorMessage = 'Merci de renseigner le nom et le niveau.';
      return;
    }
    this.enregistrement = true;
    try {
      if (this.isEdition) {
        await this.data.updateFiliere({ id: this.id!, nom: this.nom.trim(), niveau: this.niveau });
      } else {
        await this.data.addFiliere({ nom: this.nom.trim(), niveau: this.niveau });
      }
      this.ns.succes(this.isEdition ? 'Filière modifiée' : 'Filière ajoutée');
      this.router.navigate(['/filieres']);
    } catch (e) {
      this.errorMessage = this.data.messageErreur(e);
    } finally {
      this.enregistrement = false;
    }
  }
}
