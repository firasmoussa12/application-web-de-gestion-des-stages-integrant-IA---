import { CommonModule } from '@angular/common';
import { Component, ElementRef, HostListener, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { NotificationApp } from '../models/suivi.model';
import { ICONES_NOTIFICATION, relatif } from './libelles';
import { NotificationsEtat } from './notifications-etat.service';
import { IconComponent } from '../ui/icon.component';

/** Cloche de notifications (barre supérieure). */
@Component({
  selector: 'app-notifications-menu',
  standalone: true,
  imports: [IconComponent, CommonModule],
  template: `
    <div class="notif">
      <button type="button" class="btn-icon bell" (click)="ouvert.set(!ouvert())" [attr.aria-expanded]="ouvert()"
              [attr.aria-label]="etat.nonLues() + ' notification(s) non lue(s)'" title="Notifications">
        <app-icon name="bell"></app-icon><b class="dot-count" *ngIf="etat.nonLues() > 0">{{ etat.nonLues() > 99 ? '99+' : etat.nonLues() }}</b>
      </button>
      <div class="notif-panel" *ngIf="ouvert()" role="dialog" aria-label="Notifications">
        <header>
          <b>Notifications</b>
          <button type="button" class="btn-link btn-sm" *ngIf="etat.nonLues() > 0" (click)="etat.toutLire()">Tout marquer comme lu</button>
        </header>
        <div class="notif-list">
          <button type="button" class="notif-item" *ngFor="let n of etat.notifications()" [class.unread]="!n.lue" (click)="ouvrir(n)">
            <span class="notif-ico" [attr.data-type]="n.type"><app-icon [name]="icone(n.type)"></app-icon></span>
            <span class="notif-txt">
              <b>{{ n.titre }}</b>
              <small *ngIf="n.message">{{ n.message }}</small>
              <small class="muted">{{ relatif(n.creeLe) }}</small>
            </span>
          </button>
          <div class="empty-mini" *ngIf="!etat.notifications().length"><app-icon name="bell-off"></app-icon><p>Aucune notification.</p></div>
        </div>
      </div>
    </div>
  `,
})
export class NotificationsMenuComponent {
  etat = inject(NotificationsEtat);
  private router = inject(Router);
  private hote = inject(ElementRef);
  ouvert = signal(false);
  relatif = relatif;

  icone(type: string): string {
    return ICONES_NOTIFICATION[type] ?? 'info';
  }

  async ouvrir(n: NotificationApp): Promise<void> {
    await this.etat.lire(n);
    this.ouvert.set(false);
    if (n.lien && n.lien.startsWith('/')) this.router.navigateByUrl(n.lien);
  }

  @HostListener('document:click', ['$event'])
  clicExterieur(e: MouseEvent): void {
    if (this.ouvert() && !this.hote.nativeElement.contains(e.target)) this.ouvert.set(false);
  }

  @HostListener('document:keydown.escape')
  echap(): void {
    this.ouvert.set(false);
  }
}
