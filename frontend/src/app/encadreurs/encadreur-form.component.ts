import { CommonModule } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { emailValide } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

@Component({
  selector: 'app-encadreur-form',
  standalone: true,
  imports: [IconComponent, CommonModule, FormsModule, RouterLink],
  templateUrl: './encadreur-form.component.html',
})
export class EncadreurFormComponent implements OnInit {
  id: number | null = null;
  nom = '';
  prenom = '';
  fonction = '';
  email = '';
  telephone = '';
  specialite = '';
  bureau = '';
  capaciteMax = 6;
  // Lien d'activation affiché après la création du compte
  activation: { lien: string; expireDans: string; emailEnvoye: boolean } | null = null;

  introuvable = false;
  soumis = false;
  enregistrement = false;
  errorMessage = '';

  get isEdition(): boolean { return this.id !== null; }
  get emailOk(): boolean { return emailValide(this.email); }
  // Même règle que le serveur : chiffres, espaces, + ( ) . -
  get telOk(): boolean { return /^[0-9 +().\-]{6,30}$/.test(this.telephone.trim()); }

  constructor(
    private data: DataService,
    private route: ActivatedRoute,
    private router: Router,
    private ns: NotificationService
  ) {}

  async ngOnInit(): Promise<void> {
    await this.data.ready();
    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      const e = this.data.getEncadreur(Number(idParam));
      if (!e) {
        this.introuvable = true;
        return;
      }
      this.id = e.id;
      this.nom = e.nom;
      this.prenom = e.prenom;
      this.fonction = e.fonction;
      this.email = e.email ?? '';
      this.telephone = e.telephone ?? '';
      this.specialite = e.specialite ?? '';
      this.bureau = e.bureau ?? '';
      this.capaciteMax = e.capaciteMax ?? 6;
    }
  }

  async copier(): Promise<void> {
    try {
      await navigator.clipboard.writeText(this.activation?.lien ?? '');
      this.ns.succes('Lien copié');
    } catch {
      this.ns.info('Copie impossible', 'Sélectionnez le lien puis copiez-le manuellement.');
    }
  }

  async onSubmit(): Promise<void> {
    if (this.enregistrement) return;
    this.soumis = true;
    this.errorMessage = '';
    if (!this.nom.trim() || !this.prenom.trim() || !this.fonction.trim()) {
      this.errorMessage = 'Merci de renseigner le nom, le prénom et la fonction.';
      return;
    }
    if (!this.emailOk) {
      this.errorMessage = "Une adresse email valide est obligatoire : elle sert d'identifiant de connexion.";
      return;
    }
    if (this.telephone.trim() && !this.telOk) {
      this.errorMessage = 'Le numéro de téléphone est invalide.';
      return;
    }

    const encadreur = {
      nom: this.nom.trim(),
      prenom: this.prenom.trim(),
      fonction: this.fonction.trim(),
      email: this.email.trim(),
      telephone: this.telephone.trim(),
      specialite: this.specialite.trim() || null,
      bureau: this.bureau.trim() || null,
      capaciteMax: Number(this.capaciteMax) || 6,
    };
    this.enregistrement = true;
    try {
      if (this.isEdition) {
        await this.data.updateEncadreur({ id: this.id!, ...encadreur });
        this.ns.succes('Encadreur modifié');
        this.router.navigate(['/encadreurs']);
      } else {
        const r = await this.data.addEncadreur(encadreur);
        this.ns.succes('Compte encadreur créé', "Transmettez le lien d'activation.");
        this.activation = r.activation;
      }
    } catch (e) {
      this.errorMessage = this.data.messageErreur(e);
    } finally {
      this.enregistrement = false;
    }
  }
}
