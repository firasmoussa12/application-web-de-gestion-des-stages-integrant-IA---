import { CommonModule } from '@angular/common';
import { Component, ElementRef, HostListener, ViewChild, effect, inject } from '@angular/core';
import { NotificationService } from '../services/notification.service';
import { IconComponent } from '../ui/icon.component';

/** Affiche les notifications (coin de l'écran) et la boîte de confirmation. */
@Component({
  selector: 'app-ui-host',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="toasts" aria-live="polite" aria-atomic="false">
      <div class="toast" *ngFor="let n of ns.notifications(); trackBy: suivi" [ngClass]="'toast-' + n.type" [class.persistent]="!n.duree" [style.--duree]="(n.duree || 0) + 'ms'" [attr.role]="n.type === 'erreur' ? 'alert' : 'status'">
        <app-icon [name]="icone(n.type)"></app-icon>
        <div class="toast-txt"><b>{{ n.titre }}</b><span *ngIf="n.message">{{ n.message }}</span></div>
        <button type="button" class="toast-x" (click)="ns.fermer(n.id)" aria-label="Fermer la notification"><app-icon name="x"></app-icon></button>
      </div>
    </div>

    <div class="modal-backdrop" *ngIf="ns.confirmation() as c" (click)="c.resoudre(false)">
      <div class="modal" role="alertdialog" aria-modal="true" aria-labelledby="modal-titre" aria-describedby="modal-texte" (click)="$event.stopPropagation()">
        <span class="modal-ico" [class.danger]="c.danger"><app-icon [name]="c.danger ? 'triangle-alert' : 'circle-help'"></app-icon></span>
        <h3 id="modal-titre">{{ c.titre }}</h3>
        <p id="modal-texte">{{ c.message }}</p>
        <div class="modal-actions">
          <button type="button" class="btn-secondary" (click)="c.resoudre(false)">Annuler</button>
          <button #confirmer type="button" [ngClass]="c.danger ? 'btn-danger-solid' : 'btn'" (click)="c.resoudre(true)">{{ c.confirmer }}</button>
        </div>
      </div>
    </div>
  `,
})
export class UiHostComponent {
  ns = inject(NotificationService);
  @ViewChild('confirmer') private boutonConfirmer?: ElementRef<HTMLButtonElement>;
  private focusPrecedent: HTMLElement | null = null;

  constructor() {
    // Accessibilité : le focus va sur le bouton de confirmation, puis revient à l'élément d'origine
    effect(() => {
      if (this.ns.confirmation()) {
        this.focusPrecedent = document.activeElement as HTMLElement | null;
        setTimeout(() => this.boutonConfirmer?.nativeElement.focus(), 0);
      } else if (this.focusPrecedent) {
        this.focusPrecedent.focus?.();
        this.focusPrecedent = null;
      }
    });
  }

  suivi = (_: number, n: { id: number }) => n.id;

  icone(type: string): string {
    return type === 'succes' ? 'circle-check'
      : type === 'erreur' ? 'circle-x'
      : type === 'avertissement' ? 'triangle-alert' : 'info';
  }

  @HostListener('document:keydown.escape')
  echap(): void {
    this.ns.confirmation()?.resoudre(false);
  }
}
