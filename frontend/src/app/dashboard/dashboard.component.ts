import { CommonModule } from '@angular/common';
import { Component, OnInit, ViewChild, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { DashboardStagiaire } from '../models/suivi.model';
import { ApiService } from '../services/api.service';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { SuiviService } from '../services/suivi.service';
import { RecommandationsComponent } from '../recommandations/recommandations.component';
import { ActivitesComponent } from '../shared/activites.component';
import { FileDropComponent } from '../shared/file-drop.component';
import { ProgressRingComponent } from '../shared/progress-ring.component';
import { NotificationsEtat } from '../shared/notifications-etat.service';
import { STATUTS_LIVRABLE, STATUTS_STAGE, STATUTS_TACHE, dateCourte, dateHeure, joursRestants, mention, relatif } from '../shared/libelles';
import { IconComponent } from '../ui/icon.component';
import { SkeletonComponent } from '../ui/skeleton.component';
import { EmptyStateComponent } from '../ui/empty-state.component';

interface Etape { libelle: string; fait: boolean; icone: string; }

/** Espace stagiaire : suivi complet du stage + analyse intelligente du CV (Gemini). */
@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [IconComponent, SkeletonComponent, EmptyStateComponent, CommonModule, RouterLink, RecommandationsComponent, FileDropComponent, ProgressRingComponent, ActivitesComponent],
  templateUrl: './dashboard.component.html',
})
export class DashboardComponent implements OnInit {
  @ViewChild('dropCv') dropCv?: FileDropComponent;

  auth = inject(AuthService);
  data = inject(DataService);
  private suivi = inject(SuiviService);
  private ns = inject(NotificationService);
  notifs = inject(NotificationsEtat);

  d = signal<DashboardStagiaire | null>(null);
  erreur = signal('');
  statutsLivrable = STATUTS_LIVRABLE;
  statutsStage = STATUTS_STAGE;
  statutsTache = STATUTS_TACHE;
  relatif = relatif;
  dateCourte = dateCourte;
  dateHeure = dateHeure;
  mention = mention;

  stagiaireId = computed(() => this.auth.currentStagiaireId());
  stagiaire = computed(() => this.d()?.stagiaire ?? (this.stagiaireId() !== null ? this.data.getStagiaire(this.stagiaireId()!) : undefined));

  async ngOnInit(): Promise<void> {
    await this.charger();
  }

  async charger(): Promise<void> {
    try {
      this.d.set(await this.suivi.dashboardStagiaire());
      this.erreur.set('');
    } catch (e) {
      this.erreur.set(ApiService.message(e));
    }
  }

  // Parcours du stage (étapes réellement franchies)
  etapes = computed<Etape[]>(() => {
    const d = this.d();
    const s = d?.stagiaire;
    const livr = (t: string) => d?.livrables.find((l) => l.type === t);
    return [
      { libelle: 'Inscription validée', fait: s?.statut === 'accepte', icone: 'user-check' },
      { libelle: 'CV déposé', fait: !!s?.cv, icone: 'file-user' },
      { libelle: 'Sujet attribué', fait: (d?.sujets.length ?? 0) > 0, icone: 'book-check' },
      { libelle: 'Encadreur assigné', fait: (d?.encadreurs.length ?? 0) > 0, icone: 'presentation' },
      { libelle: 'Rapport validé', fait: livr('rapport')?.statut === 'valide', icone: 'file-text' },
      { libelle: 'Projet validé', fait: livr('projet')?.statut === 'valide', icone: 'file-archive' },
    ];
  });

  /** Index de la prochaine étape à franchir (mise en évidence dans la frise). */
  etapesFaites = computed(() => this.etapes().filter((e) => e.fait).length);
  prochaineEtape = computed(() => this.etapes().findIndex((e) => !e.fait));

  salutation = new Date().getHours() >= 18 ? 'Bonsoir' : 'Bonjour';

  /** Prochaine action concrète, déduite des données réelles du tableau de bord. */
  prochaineAction = computed<{ icone: string; titre: string; texte: string; lien: string; fragment?: string; cta: string; alerte: boolean } | null>(() => {
    const d = this.d();
    if (!d) return null;
    if (!d.stagiaire.cv) {
      return { icone: 'file-up', titre: 'Déposez votre CV', texte: "Il permet à l'IA de vous recommander les sujets les plus adaptés.", lien: '/dashboard', fragment: 'mon-cv', cta: 'Déposer', alerte: true };
    }
    const aCorriger = d.taches.aFaire.find((t) => t.statut === 'a_corriger');
    if (aCorriger) {
      return { icone: 'rotate-ccw', titre: `Corriger « ${aCorriger.titre} »`, texte: 'Votre encadreur a demandé des corrections sur cette tâche.', lien: '/stagiaire/taches', cta: 'Voir la tâche', alerte: true };
    }
    const enRetard = d.taches.aFaire.find((t) => t.enRetard);
    if (enRetard) {
      return { icone: 'alarm-clock', titre: `« ${enRetard.titre} » est en retard`, texte: `Échéance ${this.echeance(enRetard.dateLimite)}.`, lien: '/stagiaire/taches', cta: 'Mettre à jour', alerte: true };
    }
    const suivante = [...d.taches.aFaire].filter((t) => t.dateLimite).sort((a, b) => (a.dateLimite! < b.dateLimite! ? -1 : 1))[0] ?? d.taches.aFaire[0];
    if (suivante) {
      return { icone: 'list-checks', titre: `Prochaine tâche : ${suivante.titre}`, texte: suivante.dateLimite ? `Échéance ${this.echeance(suivante.dateLimite)}.` : 'Sans échéance fixée.', lien: '/stagiaire/taches', cta: 'Ouvrir', alerte: false };
    }
    const r = d.prochainesReunions[0];
    if (r) {
      return { icone: 'calendar-days', titre: `Prochaine réunion : ${r.titre}`, texte: this.dateHeure(r.debut), lien: '/stagiaire/reunions', cta: 'Voir', alerte: false };
    }
    return null;
  });

  joursRestantsStage = computed(() => joursRestants(this.d()?.stagiaire.dateFinStage));

  echeance(date: string | null): string {
    const j = joursRestants(date);
    return j === null ? '' : j < 0 ? `En retard de ${-j} jour(s)` : j === 0 ? "Aujourd'hui" : `Dans ${j} jour(s)`;
  }

  jour(d: string): string { return String(new Date(d.replace(' ', 'T')).getDate()); }
  mois(d: string): string { return new Date(d.replace(' ', 'T')).toLocaleDateString('fr-FR', { month: 'short' }); }

  // ---------- CV ----------
  envoiCv = signal(false);
  cvChoisi: File | null = null;
  versionCv = signal(0);

  async envoyerCv(): Promise<void> {
    const id = this.stagiaireId();
    if (!this.cvChoisi || id === null) return;
    this.envoiCv.set(true);
    try {
      await this.data.deposerCv(id, this.cvChoisi);
      this.ns.succes('CV enregistré', "Vous pouvez maintenant lancer l'analyse IA ci-dessous.");
      this.cvChoisi = null;
      this.dropCv?.reinitialiser();
      this.versionCv.update((v) => v + 1);
      await this.charger();
    } catch (e) {
      this.ns.erreur('Dépôt du CV impossible', this.data.messageErreur(e));
    } finally {
      this.envoiCv.set(false);
    }
  }
}
