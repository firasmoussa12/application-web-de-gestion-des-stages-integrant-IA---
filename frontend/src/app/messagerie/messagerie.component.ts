import { CommonModule } from '@angular/common';
import { AfterViewChecked, Component, ElementRef, OnDestroy, OnInit, ViewChild, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { Contact, Message } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { correspond } from '../shared/format';
import { relatif } from '../shared/libelles';
import { NotificationsEtat } from '../shared/notifications-etat.service';
import { SkeletonComponent } from '../ui/skeleton.component';
import { IconComponent } from '../ui/icon.component';

/**
 * Messagerie interne (3 rôles). Les interlocuteurs proposés sont ceux autorisés
 * par le serveur ; les conversations sont rafraîchies toutes les 15 secondes.
 */
@Component({
  selector: 'app-messagerie',
  standalone: true,
  imports: [SkeletonComponent, IconComponent, CommonModule, FormsModule],
  template: `
    <div class="page page-wide">
      <div class="page-header">
        <div>
          <h1>Messagerie</h1>
          <p class="page-sub">Échanges sécurisés avec {{ sousTitre() }}.</p>
        </div>
      </div>

      <div class="chat" [class.chat-open]="actif()">
        <aside class="chat-contacts">
          <div class="search"><app-icon name="search"></app-icon><input [(ngModel)]="recherche" placeholder="Rechercher un contact" aria-label="Rechercher un contact"></div>
          <div class="contact-list" role="list">
            <button type="button" class="contact" *ngFor="let c of contactsFiltres()" role="listitem" [class.active]="estActif(c)" (click)="ouvrir(c)">
              <span class="avatar" [attr.data-role]="c.role">{{ initiales(c.nom) }}</span>
              <span class="contact-txt">
                <b>{{ c.nom }}</b>
                <small>{{ c.dernier ? (c.dernier.deMoi ? 'Vous : ' : '') + (c.dernier.contenu || '📎 Pièce jointe') : c.sousTitre }}</small>
              </span>
              <span class="contact-meta">
                <small *ngIf="c.dernier">{{ relatif(c.dernier.envoyeLe) }}</small>
                <b class="side-badge" *ngIf="c.nonLus">{{ c.nonLus }}</b>
              </span>
            </button>
            <div class="empty-mini" *ngIf="!chargement() && !contacts().length"><app-icon name="user-x"></app-icon><p>Aucun interlocuteur autorisé pour le moment (un encadreur doit vous être affecté).</p></div>
            <app-skeleton *ngIf="chargement()" variant="list" [count]="5"></app-skeleton>
          </div>
        </aside>

        <section class="chat-main" *ngIf="actif() as c; else choisir">
          <header class="chat-head">
            <button type="button" class="btn-icon chat-back" (click)="actif.set(null)" aria-label="Retour aux contacts"><app-icon name="arrow-left"></app-icon></button>
            <span class="avatar" [attr.data-role]="c.role">{{ initiales(c.nom) }}</span>
            <div><b>{{ c.nom }}</b><small class="muted">{{ c.sousTitre }}</small></div>
          </header>
          <div class="chat-messages" #fil aria-live="polite">
            <div class="empty-mini" *ngIf="!messages().length"><app-icon name="message-square-text"></app-icon><p>Démarrez la conversation.</p></div>
            <div class="bubble-row" *ngFor="let m of messages(); trackBy: suivi" [class.mine]="m.deMoi">
              <div class="bubble">
                <p class="pre" *ngIf="m.contenu">{{ m.contenu }}</p>
                <a *ngIf="m.pieceJointe" class="attachment" [href]="suiviSvc.pieceJointeUrl(m.id)" target="_blank" rel="noopener"><app-icon name="paperclip"></app-icon> {{ m.pieceJointe.nom }}</a>
                <small>{{ heure(m.envoyeLe) }}<app-icon [name]="m.luLe ? 'check-check lu' : 'check'" *ngIf="m.deMoi" [title]="m.luLe ? 'Lu' : 'Envoyé'"></app-icon></small>
              </div>
            </div>
          </div>
          <form class="chat-compose" (ngSubmit)="envoyer()">
            <label class="btn-icon attach" title="Joindre un fichier (PDF, DOCX, ZIP, image — 10 Mo)">
              <app-icon name="paperclip"></app-icon>
              <input type="file" accept=".pdf,.doc,.docx,.zip,.png,.jpg,.jpeg" (change)="choisirFichier($event)" aria-label="Joindre un fichier">
            </label>
            <div class="compose-input">
              <span class="chip" *ngIf="piece"><app-icon name="file"></app-icon> {{ piece.name }} <button type="button" (click)="piece = null" aria-label="Retirer la pièce jointe"><app-icon name="x"></app-icon></button></span>
              <textarea name="texte" [(ngModel)]="texte" rows="1" maxlength="5000" placeholder="Écrire un message…" (keydown.enter)="entree($any($event))" aria-label="Message"></textarea>
            </div>
            <button type="submit" class="btn" [disabled]="envoi() || (!texte.trim() && !piece)" aria-label="Envoyer"><app-icon [name]="envoi() ? 'loader-circle spin' : 'send-horizontal'"></app-icon></button>
          </form>
        </section>
        <ng-template #choisir>
          <section class="chat-main chat-placeholder"><app-icon name="message-circle-heart"></app-icon><p>Sélectionnez une conversation.</p></section>
        </ng-template>
      </div>
    </div>
  `,
})
export class MessagerieComponent implements OnInit, OnDestroy, AfterViewChecked {
  @ViewChild('fil') fil?: ElementRef<HTMLDivElement>;
  suiviSvc = inject(SuiviService);
  private auth = inject(AuthService);
  private ns = inject(NotificationService);
  private etat = inject(NotificationsEtat);
  private route = inject(ActivatedRoute);

  contacts = signal<Contact[]>([]);
  actif = signal<Contact | null>(null);
  messages = signal<Message[]>([]);
  chargement = signal(true);
  envoi = signal(false);
  texte = '';
  recherche = '';
  piece: File | null = null;
  relatif = relatif;
  private minuteur?: ReturnType<typeof setInterval>;
  private defiler = false;

  sousTitre = computed(() => ({
    stagiaire: 'votre encadreur et l\'administration',
    encadreur: 'vos stagiaires et l\'administration',
    admin: 'les encadreurs et les stagiaires',
  } as Record<string, string>)[this.auth.role() ?? 'stagiaire']);

  contactsFiltres(): Contact[] { return this.contacts().filter((c) => correspond(this.recherche, c.nom, c.sousTitre)); }
  suivi = (_: number, m: Message) => m.id;

  async ngOnInit(): Promise<void> {
    await this.chargerContacts();
    const role = this.route.snapshot.queryParamMap.get('role');
    const id = Number(this.route.snapshot.queryParamMap.get('id'));
    const cible = this.contacts().find((c) => c.role === role && c.id === id);
    if (cible) await this.ouvrir(cible);
    this.minuteur = setInterval(() => this.rafraichir(), 15000);
  }

  ngOnDestroy(): void {
    clearInterval(this.minuteur);
  }

  ngAfterViewChecked(): void {
    if (this.defiler && this.fil) {
      this.fil.nativeElement.scrollTop = this.fil.nativeElement.scrollHeight;
      this.defiler = false;
    }
  }

  private async chargerContacts(): Promise<void> {
    try {
      this.contacts.set(await this.suiviSvc.contacts());
    } catch (e) {
      this.ns.erreur('Messagerie indisponible', ApiService.message(e));
    } finally {
      this.chargement.set(false);
    }
  }

  estActif(c: Contact): boolean {
    const a = this.actif();
    return !!a && a.role === c.role && a.id === c.id;
  }

  initiales(nom: string): string {
    const m = nom.trim().split(/\s+/);
    return ((m[0]?.[0] ?? '') + (m.length > 1 ? m[m.length - 1][0] : '')).toUpperCase();
  }

  heure(d: string): string {
    const date = new Date(d.replace(' ', 'T'));
    const auj = new Date().toDateString() === date.toDateString();
    return auj ? date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : date.toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  }

  async ouvrir(c: Contact): Promise<void> {
    this.actif.set(c);
    try {
      this.messages.set(await this.suiviSvc.conversation(c.role, c.id));
      this.defiler = true;
      this.contacts.update((l) => l.map((x) => (x.role === c.role && x.id === c.id ? { ...x, nonLus: 0 } : x)));
      this.etat.rafraichir();
    } catch (e) {
      this.ns.erreur('Conversation indisponible', ApiService.message(e));
    }
  }

  private async rafraichir(): Promise<void> {
    const c = this.actif();
    try {
      if (c) {
        const msgs = await this.suiviSvc.conversation(c.role, c.id);
        if (msgs.length !== this.messages().length) {
          this.messages.set(msgs);
          this.defiler = true;
        }
      }
      const contacts = await this.suiviSvc.contacts();
      this.contacts.set(c ? contacts.map((x) => (x.role === c.role && x.id === c.id ? { ...x, nonLus: 0 } : x)) : contacts);
    } catch { /* nouvel essai au prochain cycle */ }
  }

  choisirFichier(e: Event): void {
    const input = e.target as HTMLInputElement;
    const f = input.files?.[0] ?? null;
    if (f && f.size > 10 * 1024 * 1024) {
      this.ns.erreur('Fichier trop volumineux', '10 Mo maximum.');
      input.value = '';
      return;
    }
    this.piece = f;
    input.value = '';
  }

  entree(e: KeyboardEvent): void {
    if (!e.shiftKey) {
      e.preventDefault();
      this.envoyer();
    }
  }

  async envoyer(): Promise<void> {
    const c = this.actif();
    if (!c || (!this.texte.trim() && !this.piece) || this.envoi()) return;
    this.envoi.set(true);
    try {
      const m = await this.suiviSvc.envoyerMessage(c.role, c.id, this.texte.trim(), this.piece);
      this.messages.update((l) => [...l, m]);
      this.contacts.update((l) => l.map((x) => (x.role === c.role && x.id === c.id ? { ...x, dernier: m } : x)));
      this.texte = '';
      this.piece = null;
      this.defiler = true;
    } catch (e) {
      this.ns.erreur('Message non envoyé', ApiService.message(e));
    } finally {
      this.envoi.set(false);
    }
  }
}
