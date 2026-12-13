import { CommonModule } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AuthService, erreurMotDePasse } from '../services/auth.service';
import { IconComponent } from '../ui/icon.component';
import { LogoComponent } from '../ui/logo.component';

/** Activation d'un compte encadreur : définition sécurisée du mot de passe initial. */
@Component({
  selector: 'app-activer-compte',
  standalone: true,
  imports: [LogoComponent, IconComponent, CommonModule, FormsModule, RouterLink],
  template: `
    <div class="auth-page">
      <div class="auth-layout">
        <aside class="auth-aside">
      <app-logo class="logo-on-dark" sousTitre="Plateforme de suivi des stages"></app-logo>
          <div>
            <h2>Bienvenue dans l'espace encadreur</h2>
            <p>Votre compte a été créé par l'administrateur. Choisissez votre mot de passe : il n'est connu que de vous.</p>
          </div>
          <ul class="auth-points">
            <li><app-icon name="users"></app-icon> Suivez vos stagiaires, leurs tâches et leurs livrables</li>
            <li><app-icon name="award"></app-icon> Évaluez-les et exportez les fiches en PDF</li>
            <li><app-icon name="calendar-days"></app-icon> Planifiez vos réunions et échangez en toute sécurité</li>
          </ul>
        </aside>
        <div class="auth-card">
      <a class="auth-mobile-brand" routerLink="/" aria-label="Accueil"><app-logo></app-logo></a>
          <div *ngIf="chargement()" class="skeleton-list"><div class="skeleton"></div></div>

          <div *ngIf="!chargement() && invalide()" class="auth-success">
            <span class="icon-circle danger"><app-icon name="link"></app-icon></span>
            <h1>Lien invalide ou expiré</h1>
            <p class="muted">{{ invalide() }}</p>
            <a class="btn" routerLink="/login">Aller à la connexion</a>
          </div>

          <div *ngIf="termine()" class="auth-success">
            <span class="icon-circle"><app-icon name="check"></app-icon></span>
            <h1>Compte activé</h1>
            <p class="muted">Vous pouvez maintenant vous connecter avec <b>{{ infos()?.email }}</b>.</p>
            <a class="btn" routerLink="/login">Se connecter</a>
          </div>

          <ng-container *ngIf="!chargement() && !invalide() && !termine() && infos() as i">
            <div class="auth-head">
              <h1>Activer mon compte</h1>
              <p>{{ i.prenom }} {{ i.nom }} · {{ i.email }}</p>
            </div>
            <form class="form" (ngSubmit)="activer()" novalidate>
              <div class="field">
                <label for="mdp">Mot de passe</label>
                <div class="input-pwd"><input id="mdp" [type]="voir ? 'text' : 'password'" name="mdp" [(ngModel)]="mdp" autocomplete="new-password" required>
                  <button type="button" class="pwd-eye" (click)="voir = !voir" [attr.aria-label]="voir ? 'Masquer' : 'Afficher'"><app-icon [name]="voir ? 'eye-off' : 'eye'"></app-icon></button></div>
                <span class="field-hint">8 caractères minimum, avec au moins une lettre et un chiffre.</span>
              </div>
              <div class="field">
                <label for="conf">Confirmation</label>
                <input id="conf" [type]="voir ? 'text' : 'password'" name="conf" [(ngModel)]="confirmation" autocomplete="new-password" required>
              </div>
              <div class="field">
                <label for="q">Question de sécurité <span class="opt">(mot de passe oublié)</span></label>
                <select id="q" name="q" [(ngModel)]="question"><option *ngFor="let q of i.questions" [value]="q">{{ q }}</option></select>
              </div>
              <div class="field"><label for="r">Réponse</label><input id="r" name="r" [(ngModel)]="reponse" maxlength="100" autocomplete="off"></div>
              <p class="alert alert-error" *ngIf="erreur()"><app-icon name="circle-alert"></app-icon> {{ erreur() }}</p>
              <button type="submit" class="btn btn-lg btn-block" [disabled]="envoi()"><app-icon [name]="envoi() ? 'loader-circle spin' : 'shield-check'"></app-icon> Activer mon compte</button>
            </form>
          </ng-container>
        </div>
      </div>
    </div>
  `,
})
export class ActiverCompteComponent implements OnInit {
  private auth = inject(AuthService);
  private route = inject(ActivatedRoute);
  token = this.route.snapshot.paramMap.get('token') ?? '';
  infos = signal<{ prenom: string; nom: string; email: string; questions: string[] } | null>(null);
  chargement = signal(true);
  invalide = signal('');
  termine = signal(false);
  envoi = signal(false);
  erreur = signal('');
  mdp = '';
  confirmation = '';
  question = '';
  reponse = '';
  voir = false;

  async ngOnInit(): Promise<void> {
    try {
      const i = await this.auth.infosActivation(this.token);
      this.infos.set(i);
      this.question = i.questions[0] ?? '';
    } catch (e) {
      this.invalide.set(this.auth.messageErreur(e, "Ce lien d'activation est invalide ou a expiré."));
    } finally {
      this.chargement.set(false);
    }
  }

  async activer(): Promise<void> {
    this.erreur.set('');
    const err = erreurMotDePasse(this.mdp);
    if (err) return this.erreur.set(err);
    if (this.mdp !== this.confirmation) return this.erreur.set('Les deux mots de passe ne correspondent pas.');
    if (this.reponse.trim().length < 2) return this.erreur.set('Merci de répondre à la question de sécurité (2 caractères minimum).');
    this.envoi.set(true);
    try {
      await this.auth.activerCompte({ token: this.token, password: this.mdp, passwordConfirmation: this.confirmation, question: this.question, reponse: this.reponse });
      this.termine.set(true);
    } catch (e) {
      this.erreur.set(this.auth.messageErreur(e));
    } finally {
      this.envoi.set(false);
    }
  }
}
