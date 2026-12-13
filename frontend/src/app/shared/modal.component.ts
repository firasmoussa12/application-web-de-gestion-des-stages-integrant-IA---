import { CommonModule } from '@angular/common';
import { Component, EventEmitter, HostListener, Input, Output } from '@angular/core';
import { IconComponent } from '../ui/icon.component';

/** Fenêtre modale accessible (Échap, clic à l'extérieur, focus sur la boîte). */
@Component({
  selector: 'app-modal',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="modal-backdrop" (click)="fermer.emit()">
      <div class="modal modal-app" [class.modal-lg]="large" [class.drawer]="tiroir" role="dialog" aria-modal="true"
           [attr.aria-label]="titre" (click)="$event.stopPropagation()" tabindex="-1">
        <header class="modal-head">
          <div>
            <h3>{{ titre }}</h3>
            <p *ngIf="sousTitre" class="muted small">{{ sousTitre }}</p>
          </div>
          <button type="button" class="btn-icon" (click)="fermer.emit()" aria-label="Fermer"><app-icon name="x"></app-icon></button>
        </header>
        <div class="modal-body"><ng-content></ng-content></div>
        <footer class="modal-foot"><ng-content select="[pied]"></ng-content></footer>
      </div>
    </div>
  `,
})
export class ModalComponent {
  @Input() titre = '';
  @Input() sousTitre = '';
  @Input() large = false;
  @Input() tiroir = false;
  @Output() fermer = new EventEmitter<void>();

  @HostListener('document:keydown.escape')
  echap(): void {
    this.fermer.emit();
  }
}
