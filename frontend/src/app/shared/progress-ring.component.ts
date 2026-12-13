import { Component, Input } from '@angular/core';

/** Anneau de progression (conic-gradient) avec pourcentage au centre. */
@Component({
  selector: 'app-progress-ring',
  standalone: true,
  template: `
    <div class="ring" [style.--p]="valeur" [style.--taille.px]="taille" role="progressbar"
         [attr.aria-valuenow]="valeur" aria-valuemin="0" aria-valuemax="100" [attr.aria-label]="libelle">
      <span>{{ vide ? '—' : valeur + '%' }}</span>
    </div>
  `,
})
export class ProgressRingComponent {
  @Input() valeur = 0;
  @Input() taille = 64;
  @Input() vide = false;
  @Input() libelle = 'Progression';
}
