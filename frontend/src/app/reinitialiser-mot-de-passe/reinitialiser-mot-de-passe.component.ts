import { CommonModule } from '@angular/common';
import { Component } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AuthService, erreurMotDePasse } from '../services/auth.service';
import { IconComponent } from '../ui/icon.component';
import { LogoComponent } from '../ui/logo.component';

// Page ouverte après la bonne réponse à la question de sécurité :
// /reinitialiser-mot-de-passe/<jeton>
@Component({
  selector: 'app-reinitialiser-mot-de-passe',
  standalone: true,
  imports: [LogoComponent, IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './reinitialiser-mot-de-passe.component.html',
})
export class ReinitialiserMotDePasseComponent {
  token: string;
  password = '';
  passwordConfirmation = '';
  afficher = false;

  message = '';
  errorMessage = '';
  chargement = false;
  termine = false;
  soumis = false;

  constructor(private route: ActivatedRoute, private auth: AuthService) {
    this.token = this.route.snapshot.paramMap.get('token') ?? '';
  }

  // Même règle que le serveur (8 caractères, une lettre et un chiffre)
  get erreurPwd(): string | null { return erreurMotDePasse(this.password); }

  async onSubmit(): Promise<void> {
    if (this.chargement) return;
    this.soumis = true;
    this.errorMessage = '';

    if (!/^[a-f0-9]{64}$/.test(this.token)) {
      this.errorMessage = 'Ce lien de réinitialisation est invalide. Merci de refaire une demande.';
      return;
    }
    if (this.erreurPwd) {
      this.errorMessage = this.erreurPwd;
      return;
    }
    if (this.password !== this.passwordConfirmation) {
      this.errorMessage = 'Les deux mots de passe ne correspondent pas.';
      return;
    }

    this.chargement = true;
    try {
      this.message = await this.auth.reinitialiserMotDePasse(this.token, this.password, this.passwordConfirmation);
      this.password = this.passwordConfirmation = '';
      this.termine = true;
    } catch (error) {
      this.errorMessage = this.auth.messageErreur(error);
    } finally {
      this.chargement = false;
    }
  }
}
