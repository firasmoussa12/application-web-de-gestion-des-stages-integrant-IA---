import { CommonModule } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule, NgForm } from '@angular/forms';
import { AuthService, erreurMotDePasse } from '../services/auth.service';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-mon-compte',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule],
  templateUrl: './mon-compte.component.html',
})
export class MonCompteComponent implements OnInit {
  auth = inject(AuthService);
  private ns = inject(NotificationService);

  questionActuelle = signal<string | null>(null);
  profil: any = null;
  profilForm = { fonction: '', specialite: '', bureau: '', telephone: '' };
  erreurProfil = '';
  enregistrementProfil = false;
  questions = signal<string[]>([]);
  erreurChargement = signal('');

  // Mot de passe
  actuel = '';
  nouveau = '';
  confirmation = '';
  erreurMdpServeur = '';
  enregistrementMdp = false;

  // Question de sécurité
  question = '';
  reponse = '';
  motDePasseQ = '';
  erreurQServeur = '';
  enregistrementQ = false;

  get erreurNouveau(): string | null { return erreurMotDePasse(this.nouveau); }

  async ngOnInit(): Promise<void> {
    try {
      const e = await this.auth.etatCompte();
      this.questionActuelle.set(e.question);
      this.questions.set(e.questions);
      this.question = e.question ?? e.questions[0] ?? '';
      if (e.role !== 'admin') {
        this.profil = e.profil;
        this.profilForm = { fonction: e.profil.fonction ?? '', specialite: e.profil.specialite ?? '', bureau: e.profil.bureau ?? '', telephone: e.profil.telephone ?? '' };
      }
    } catch (err) {
      this.erreurChargement.set(this.auth.messageErreur(err));
    }
  }

  async enregistrerProfil(): Promise<void> {
    this.enregistrementProfil = true;
    this.erreurProfil = '';
    const corps: Record<string, string | null> = { telephone: this.profilForm.telephone.trim() || null };
    if (this.auth.role() === 'encadreur') {
      corps['fonction'] = this.profilForm.fonction.trim();
      corps['specialite'] = this.profilForm.specialite.trim() || null;
      corps['bureau'] = this.profilForm.bureau.trim() || null;
    }
    try {
      this.profil = await this.auth.modifierProfil(corps);
      this.ns.succes('Profil mis à jour');
    } catch (e) {
      this.erreurProfil = this.auth.messageErreur(e);
    } finally {
      this.enregistrementProfil = false;
    }
  }

  async changerMotDePasse(f: NgForm): Promise<void> {
    if (!f.valid || this.erreurNouveau || this.nouveau !== this.confirmation || this.enregistrementMdp) return;
    this.enregistrementMdp = true;
    this.erreurMdpServeur = '';
    try {
      const msg = await this.auth.changerMotDePasse(this.actuel, this.nouveau, this.confirmation);
      this.ns.succes('Mot de passe modifié', msg);
      f.resetForm();
      this.actuel = this.nouveau = this.confirmation = '';
    } catch (e) {
      this.erreurMdpServeur = this.auth.messageErreur(e);
    } finally {
      this.enregistrementMdp = false;
    }
  }

  async changerQuestion(f: NgForm): Promise<void> {
    if (!f.valid || this.reponse.trim().length < 2 || this.enregistrementQ) return;
    this.enregistrementQ = true;
    this.erreurQServeur = '';
    try {
      const msg = await this.auth.changerQuestion(this.motDePasseQ, this.question, this.reponse);
      this.ns.succes('Question de sécurité enregistrée', msg);
      this.questionActuelle.set(this.question);
      const q = this.question;
      f.resetForm({ question: q });
      this.question = q;
      this.reponse = this.motDePasseQ = '';
    } catch (e) {
      this.erreurQServeur = this.auth.messageErreur(e);
    } finally {
      this.enregistrementQ = false;
    }
  }
}
