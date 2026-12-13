import { Injectable, inject, signal } from '@angular/core';
import { NotificationApp } from '../models/suivi.model';
import { AuthService } from '../services/auth.service';
import { SuiviService } from '../services/suivi.service';

/** État partagé des notifications et des messages non lus (actualisé toutes les 60 s). */
@Injectable({ providedIn: 'root' })
export class NotificationsEtat {
  private suivi = inject(SuiviService);
  private auth = inject(AuthService);

  notifications = signal<NotificationApp[]>([]);
  nonLues = signal(0);
  messagesNonLus = signal(0);
  private minuteur?: ReturnType<typeof setInterval>;

  demarrer(): void {
    this.arreter();
    this.rafraichir();
    this.minuteur = setInterval(() => this.rafraichir(), 60000);
  }

  arreter(): void {
    clearInterval(this.minuteur);
    this.notifications.set([]);
    this.nonLues.set(0);
    this.messagesNonLus.set(0);
  }

  async rafraichir(): Promise<void> {
    if (!this.auth.isLoggedIn()) return;
    try {
      const r = await this.suivi.notifications();
      this.notifications.set(r.notifications);
      this.nonLues.set(r.nonLues);
      this.messagesNonLus.set(r.messagesNonLus);
    } catch { /* silencieux : la cloche reste sur l'état précédent */ }
  }

  async lire(n: NotificationApp): Promise<void> {
    if (n.lue) return;
    try {
      const r = await this.suivi.lireNotification(n.id);
      this.nonLues.set(r.nonLues);
      this.notifications.update((l) => l.map((x) => (x.id === n.id ? { ...x, lue: true } : x)));
    } catch { /* ignoré */ }
  }

  async toutLire(): Promise<void> {
    try {
      await this.suivi.toutLire();
      this.nonLues.set(0);
      this.notifications.update((l) => l.map((x) => ({ ...x, lue: true })));
    } catch { /* ignoré */ }
  }
}
