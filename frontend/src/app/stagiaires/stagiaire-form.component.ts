import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { erreurMotDePasse } from '../services/auth.service';
import { NotificationService } from '../services/notification.service';
import { FileDropComponent } from '../shared/file-drop.component';
import { emailValide, libelleStatut } from '../shared/format';
import { StatutStagiaire } from '../models/stagiaire.model';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-stagiaire-form',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink, FileDropComponent],
  templateUrl: './stagiaire-form.component.html',
})
export class StagiaireFormComponent implements OnInit {
  id: number | null = null;
  nom = '';
  prenom = '';
  filiereId: number | null = null;
  email = '';
  password = '';
  cvFile: File | null = null;

  statutExistant: StatutStagiaire = 'accepte';
  cvActuel = false;
  introuvable = false;
  pret = false;

  errorMessage = '';
  enregistrement = false;
  soumis = false;

  libelleStatut = libelleStatut;

  get isEdition(): boolean { return this.id !== null; }
  get emailOk(): boolean { return emailValide(this.email); }
  /** Mot de passe obligatoire à la création, facultatif en modification (vide = inchangé). */
  get erreurPwd(): string | null {
    if (!this.password) return this.isEdition ? null : 'Le mot de passe est obligatoire.';
    return erreurMotDePasse(this.password);
  }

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
      const s = this.data.getStagiaire(Number(idParam));
      if (!s) {
        // Identifiant inconnu : on n'affiche pas un formulaire de création à la place
        this.introuvable = true;
      } else {
        this.id = s.id;
        this.nom = s.nom;
        this.prenom = s.prenom;
        this.filiereId = s.filiereId;
        this.email = s.email;
        this.cvActuel = !!s.cv;
        this.statutExistant = s.statut;
      }
    } else if (this.data.filieres().length === 1) {
      this.filiereId = this.data.filieres()[0].id;
    }
    this.pret = true;
  }

  async onSubmit(): Promise<void> {
    if (this.enregistrement) return;
    this.soumis = true;
    this.errorMessage = '';

    if (!this.nom.trim() || !this.prenom.trim() || this.filiereId === null || !this.email.trim()) {
      this.errorMessage = 'Merci de renseigner tous les champs obligatoires.';
      return;
    }
    if (!this.emailOk) {
      this.errorMessage = "L'adresse email est invalide.";
      return;
    }
    if (this.erreurPwd) {
      this.errorMessage = this.erreurPwd;
      return;
    }
    if (this.data.emailPris(this.email, this.id)) {
      this.errorMessage = 'Cette adresse email est déjà utilisée par un autre stagiaire.';
      return;
    }

    this.enregistrement = true;
    try {
      const donnees = {
        nom: this.nom.trim(),
        prenom: this.prenom.trim(),
        filiereId: this.filiereId,
        email: this.email.trim(),
        password: this.password,
      };
      const { cvErreur } = this.isEdition
        ? await this.data.updateStagiaire({ ...donnees, id: this.id!, statut: this.statutExistant }, this.cvFile)
        : await this.data.addStagiaire(donnees, this.cvFile);

      this.password = '';
      this.ns.succes(this.isEdition ? 'Stagiaire modifié' : 'Stagiaire ajouté');
      if (cvErreur) {
        this.ns.erreur('Le CV n\'a pas été enregistré', cvErreur);
      }
      this.router.navigate(['/stagiaires']);
    } catch (error) {
      this.errorMessage = this.data.messageErreur(error);
    } finally {
      this.enregistrement = false;
    }
  }
}
