import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { IconComponent } from '../ui/icon.component';

/**
 * Zone de dépôt de fichier (glisser-déposer ou clic).
 * Vérifie l'extension et la taille avant l'envoi ; le serveur refait
 * toutes les vérifications (MIME réel, signature, taille).
 */
@Component({
  selector: 'app-file-drop',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <label class="dropzone" [class.over]="survol" [class.filled]="!!fichier" [class.disabled]="disabled"
           (dragover)="$event.preventDefault(); survol = true" (dragleave)="survol = false" (drop)="deposer($event)">
      <input type="file" [accept]="accept" [disabled]="disabled" (change)="choisir($event)" [attr.aria-label]="libelle" />
      <span class="dz-ico"><app-icon [name]="fichier ? 'file-check' : icone"></app-icon></span>
      <span class="dz-txt">
        <b>{{ fichier ? fichier.name : libelle }}</b>
        <small *ngIf="!fichier">Glissez-déposez ou cliquez · {{ formats }} · {{ maxMo }} Mo max</small>
        <small *ngIf="fichier">{{ (fichier.size / 1024 / 1024) | number: '1.0-2' }} Mo · cliquez pour changer</small>
      </span>
    </label>
    <p class="field-error" *ngIf="erreur" role="alert"><app-icon name="circle-alert"></app-icon> {{ erreur }}</p>
  `,
})
export class FileDropComponent {
  @Input() accept = '.pdf,.docx';
  @Input() maxMo = 5;
  @Input() libelle = 'Déposez votre fichier';
  @Input() icone = 'cloud-upload';
  @Input() disabled = false;
  @Output() fichierChange = new EventEmitter<File | null>();

  fichier: File | null = null;
  erreur = '';
  survol = false;

  get formats(): string {
    return this.accept.split(',').map((e) => e.trim().replace('.', '').toUpperCase()).join(', ');
  }

  choisir(event: Event): void {
    const input = event.target as HTMLInputElement;
    this.valider(input.files?.[0] ?? null);
    input.value = '';
  }

  deposer(event: DragEvent): void {
    event.preventDefault();
    this.survol = false;
    if (!this.disabled) {
      this.valider(event.dataTransfer?.files?.[0] ?? null);
    }
  }

  reinitialiser(): void {
    this.fichier = null;
    this.erreur = '';
  }

  private valider(f: File | null): void {
    this.erreur = '';
    if (!f) {
      return;
    }
    const ext = '.' + (f.name.split('.').pop() ?? '').toLowerCase();
    const autorisees = this.accept.split(',').map((e) => e.trim().toLowerCase());
    if (!autorisees.includes(ext)) {
      this.erreur = `Format non accepté. Formats autorisés : ${this.formats}.`;
      return;
    }
    if (f.size === 0) {
      this.erreur = 'Le fichier est vide.';
      return;
    }
    if (f.size > this.maxMo * 1024 * 1024) {
      this.erreur = `Le fichier dépasse ${this.maxMo} Mo.`;
      return;
    }
    this.fichier = f;
    this.fichierChange.emit(f);
  }
}
