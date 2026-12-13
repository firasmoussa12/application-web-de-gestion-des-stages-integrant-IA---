import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { AuthService, erreurMotDePasse } from '../services/auth.service';
import { emailValide } from '../shared/format';
import { FileDropComponent } from '../shared/file-drop.component';
import { IconComponent } from '../ui/icon.component';
import { LogoComponent } from '../ui/logo.component';

@Component({
  selector: 'app-inscription',
  standalone: true,
  imports: [LogoComponent, IconComponent, CommonModule, FormsModule, RouterLink, FileDropComponent],
  templateUrl: './inscription.component.html',
})
export class InscriptionComponent implements OnInit {
  nom = '';
  prenom = '';
  filiereId: number | null = null;
  email = '';
  password = '';
  passwordConfirmation = '';
  afficherMotDePasse = false;

  // Question de sécurité (obligatoire) : seule méthode de récupération du mot de passe
  questions: string[] = [];
  question = '';
  reponse = '';

  // CV du stagiaire (obligatoire)
  cvFile: File | null = null;

  errorMessage = '';
  demandeEnvoyee = false;
  chargement = false;
  soumis = false;

  get emailOk(): boolean { return emailValide(this.email); }
  get erreurPwd(): string | null { return erreurMotDePasse(this.password); }

  get reponseOk(): boolean { return this.reponse.trim().length >= 2; }

  constructor(public data: DataService, private auth: AuthService) {}

  async ngOnInit(): Promise<void> {
    try {
      this.questions = await this.auth.listeQuestionsSecurite();
    } catch {
      this.errorMessage = 'Impossible de charger les questions de sécurité. Merci de recharger la page.';
    }
    await this.data.ready();
    // Une seule filière : présélectionnée ; sinon le candidat choisit explicitement
    if (this.data.filieres().length === 1 && this.filiereId === null) {
      this.filiereId = this.data.filieres()[0].id;
    }
  }

  /** Indicateur de robustesse du mot de passe (0 à 4). */
  get force(): number {
    const p = this.password;
    let f = 0;
    if (p.length >= 8) f++;
    if (p.length >= 12) f++;
    if (/[A-Za-z]/.test(p) && /\d/.test(p)) f++;
    if (/[^A-Za-z0-9]/.test(p) || (/[a-z]/.test(p) && /[A-Z]/.test(p))) f++;
    return f;
  }

  async onSubmit(): Promise<void> {
    if (this.chargement) return;
    this.soumis = true;
    if (!this.nom.trim() || !this.prenom.trim() || this.filiereId === null || !this.email.trim() || !this.password) {
      this.errorMessage = 'Merci de remplir tous les champs obligatoires.';
      return;
    }
    if (!this.emailOk) {
      this.errorMessage = "L'adresse email est invalide.";
      return;
    }
    const err = erreurMotDePasse(this.password);
    if (err) {
      this.errorMessage = err;
      return;
    }
    if (this.password !== this.passwordConfirmation) {
      this.errorMessage = 'Les deux mots de passe ne correspondent pas.';
      return;
    }
    if (!this.question) {
      this.errorMessage = 'Merci de choisir une question de sécurité.';
      return;
    }
    if (!this.reponseOk) {
      this.errorMessage = 'La réponse à la question de sécurité doit contenir au moins 2 caractères.';
      return;
    }
    if (!this.cvFile) {
      this.errorMessage = 'Merci de déposer votre CV (PDF, DOCX ou DOC).';
      return;
    }

    this.errorMessage = '';
    this.chargement = true;
    try {
      await this.data.demanderInscription(
        {
          nom: this.nom.trim(),
          prenom: this.prenom.trim(),
          filiereId: this.filiereId,
          email: this.email.trim(),
          password: this.password,
        },
        this.cvFile,
        { question: this.question, reponse: this.reponse.trim() }
      );
      this.reponse = '';
      this.password = '';
      this.passwordConfirmation = '';
      this.demandeEnvoyee = true;
    } catch (error) {
      this.errorMessage = this.data.messageErreur(
        error,
        "Une erreur est survenue lors de l'envoi de votre demande. Merci de réessayer."
      );
    } finally {
      this.chargement = false;
    }
  }
}
