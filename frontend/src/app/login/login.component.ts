import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';
import { LogoComponent } from '../ui/logo.component';
import { AuthIllustrationComponent } from '../ui/auth-illustration.component';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [IconComponent, LogoComponent, AuthIllustrationComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './login.component.html',
})
export class LoginComponent implements OnInit {
  username = '';
  password = '';
  errorMessage = '';
  infoMessage = '';
  chargement = false;
  afficherMotDePasse = false;
  soumis = false;

  constructor(
    private auth: AuthService,
    private data: DataService,
    private router: Router,
    private route: ActivatedRoute,
    private ns: NotificationService
  ) {}

  ngOnInit(): void {
    if (this.route.snapshot.queryParamMap.get('expiree')) {
      this.infoMessage = 'Votre session a expiré. Merci de vous reconnecter.';
    }
  }

  async onSubmit(): Promise<void> {
    if (this.chargement) return;
    this.soumis = true;
    if (!this.username.trim() || !this.password) {
      this.errorMessage = 'Merci de saisir votre identifiant et votre mot de passe.';
      return;
    }
    this.chargement = true;
    this.errorMessage = '';
    this.infoMessage = '';
    const resultat = await this.auth.login(this.username, this.password);

    switch (resultat) {
      case 'ok':
        this.password = '';
        await this.data.charger();
        this.chargement = false;
        this.ns.succes(`Bienvenue, ${this.auth.currentUser()}`);
        this.router.navigate([this.auth.espace()]);
        return;
      case 'en_attente':
        this.errorMessage = "Votre demande d'inscription est en attente de validation par l'administrateur.";
        break;
      case 'desactive':
        this.errorMessage = "Votre compte encadreur a été désactivé. Merci de contacter l'administrateur.";
        break;
      case 'refuse':
        this.errorMessage = "Votre demande d'inscription a été refusée. Merci de contacter l'administrateur.";
        break;
      case 'trop_de_tentatives':
        this.errorMessage = 'Trop de tentatives de connexion. Merci de patienter 15 minutes avant de réessayer.';
        break;
      case 'injoignable':
      case 'erreur_serveur':
        this.errorMessage = this.auth.derniereErreur();
        break;
      default:
        this.errorMessage = 'Identifiant ou mot de passe incorrect.';
    }
    this.chargement = false;
  }
}
