import { CommonModule } from '@angular/common';
import { Component } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { IconComponent } from '../ui/icon.component';
import { LogoComponent } from '../ui/logo.component';

/**
 * Mot de passe oublié : récupération uniquement par question de sécurité.
 * 1. le stagiaire saisit son email → sa question s'affiche
 * 2. bonne réponse → jeton à usage unique → page « Nouveau mot de passe »
 */
@Component({
  selector: 'app-mot-de-passe-oublie',
  standalone: true,
  imports: [LogoComponent, IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './mot-de-passe-oublie.component.html',
})
export class MotDePasseOublieComponent {

  email = '';
  question = '';
  reponse = '';

  errorMessage = '';
  chargement = false;

  constructor(private auth: AuthService, private router: Router) {}

  private emailValide(): boolean {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.email.trim());
  }

  changerEmail(): void {
    this.question = '';
    this.reponse = '';
    this.errorMessage = '';
  }

  async onSubmit(): Promise<void> {
    if (this.chargement) return;
    this.errorMessage = '';

    if (!this.emailValide()) {
      this.errorMessage = 'Veuillez saisir une adresse email valide.';
      return;
    }
    if (this.question && this.reponse.trim().length < 2) {
      this.errorMessage = 'Veuillez saisir votre réponse.';
      return;
    }

    this.chargement = true;
    try {
      if (!this.question) {
        this.question = await this.auth.questionRecuperation(this.email);
      } else {
        const token = await this.auth.verifierReponseSecurite(this.email, this.reponse);
        await this.router.navigate(['/reinitialiser-mot-de-passe', token]);
      }
    } catch (error) {
      this.errorMessage = this.auth.messageErreur(error);
    } finally {
      this.chargement = false;
    }
  }

  get libelleBouton(): string {
    if (this.chargement) return 'Vérification…';
    return this.question ? 'Vérifier ma réponse' : 'Afficher ma question';
  }
}
