import { Injectable, signal } from '@angular/core';

export type TypeNotification = 'succes' | 'erreur' | 'info' | 'avertissement';

export interface Notification {
  id: number;
  type: TypeNotification;
  titre: string;
  message?: string;
  /** Durée d'affichage (ms) ; 0 = reste affichée. Sert aussi à la barre de temps du toast. */
  duree?: number;
}

export interface DemandeConfirmation {
  titre: string;
  message: string;
  confirmer: string;
  danger: boolean;
  resoudre: (ok: boolean) => void;
}

/** Notifications (toasts) et boîtes de confirmation de l'application. */
@Injectable({ providedIn: 'root' })
export class NotificationService {
  notifications = signal<Notification[]>([]);
  confirmation = signal<DemandeConfirmation | null>(null);
  private compteur = 0;

  afficher(type: TypeNotification, titre: string, message?: string, dureeMs = 4500): void {
    const id = ++this.compteur;
    this.notifications.update((liste) => [...liste.slice(-3), { id, type, titre, message, duree: dureeMs }]);
    if (dureeMs > 0) {
      setTimeout(() => this.fermer(id), dureeMs);
    }
  }

  succes(titre: string, message?: string): void { this.afficher('succes', titre, message); }
  erreur(titre: string, message?: string): void { this.afficher('erreur', titre, message, 7000); }
  info(titre: string, message?: string): void { this.afficher('info', titre, message); }

  fermer(id: number): void {
    this.notifications.update((liste) => liste.filter((n) => n.id !== id));
  }

  /** Remplace window.confirm() par une boîte de dialogue accessible. */
  confirmer(titre: string, message: string, options: { confirmer?: string; danger?: boolean } = {}): Promise<boolean> {
    return new Promise((resolve) => {
      this.confirmation.set({
        titre,
        message,
        confirmer: options.confirmer ?? 'Confirmer',
        danger: options.danger ?? false,
        resoudre: (ok: boolean) => {
          this.confirmation.set(null);
          resolve(ok);
        },
      });
    });
  }
}
