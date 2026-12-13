import { Routes } from '@angular/router';

import { adminGuard, authGuard, encadreurGuard, stagiaireGuard, visiteurGuard } from './guards/auth.guard';

import { AccueilComponent } from './accueil/accueil.component';

import { LoginComponent } from './login/login.component';
import { InscriptionComponent } from './inscription/inscription.component';
import { MotDePasseOublieComponent } from './mot-de-passe-oublie/mot-de-passe-oublie.component';
import { ReinitialiserMotDePasseComponent } from './reinitialiser-mot-de-passe/reinitialiser-mot-de-passe.component';

import { StagiairesComponent } from './stagiaires/stagiaires.component';
import { StagiaireFormComponent } from './stagiaires/stagiaire-form.component';
import { StagiaireEncadreursComponent } from './stagiaires/stagiaire-encadreurs.component';

import { FilieresComponent } from './filieres/filieres.component';
import { FiliereFormComponent } from './filieres/filiere-form.component';

import { EncadreursComponent } from './encadreurs/encadreurs.component';
import { EncadreurFormComponent } from './encadreurs/encadreur-form.component';

import { SujetsComponent } from './sujets/sujets.component';
import { SujetFormComponent } from './sujets/sujet-form.component';

import { DashboardComponent } from './dashboard/dashboard.component';
import { AssistantIaComponent } from './assistant-ia/assistant-ia.component';
import { TableauDeBordComponent } from './tableau-de-bord/tableau-de-bord.component';
import { InscriptionsAdminComponent } from './inscriptions-admin/inscriptions-admin.component';
import { RapportsComponent } from './rapports/rapports.component';
import { MonCompteComponent } from './mon-compte/mon-compte.component';

export const routes: Routes = [

  // Page d'accueil publique (présentation + vidéo)
  {
    path: '',
    component: AccueilComponent,
    pathMatch: 'full',
    title: 'Gestion des stages — Plateforme de gestion des stagiaires',
  },

  // Authentification
  {
    path: 'login',
    component: LoginComponent,
    canActivate: [visiteurGuard],
    title: 'Connexion — Gestion des stages',
  },

  {
    path: 'inscription',
    component: InscriptionComponent,
    canActivate: [visiteurGuard],
    title: 'Demande d\'inscription — Gestion des stages',
  },

  // Mot de passe oublié (question de sécurité uniquement)
  { path: 'mot-de-passe-oublie', component: MotDePasseOublieComponent, canActivate: [visiteurGuard], title: 'Mot de passe oublié — Gestion des stages' },

  // Jeton à usage unique obtenu après la bonne réponse à la question de sécurité
  { path: 'reinitialiser-mot-de-passe/:token', component: ReinitialiserMotDePasseComponent, title: 'Nouveau mot de passe — Gestion des stages' },

  // Activation d'un compte encadreur (lien unique généré par l'administrateur)
  { path: 'activer-compte/:token', loadComponent: () => import('./activer-compte/activer-compte.component').then((m) => m.ActiverCompteComponent), title: 'Activation du compte — Gestion des stages' },

  // ======================= Espace encadreur =======================
  { path: 'encadreur/dashboard', loadComponent: () => import('./encadreur/encadreur-dashboard.component').then((m) => m.EncadreurDashboardComponent), canActivate: [encadreurGuard], title: 'Tableau de bord encadreur — Gestion des stages' },
  { path: 'encadreur/stagiaires', loadComponent: () => import('./encadreur/mes-stagiaires.component').then((m) => m.MesStagiairesComponent), canActivate: [encadreurGuard], title: 'Mes stagiaires — Gestion des stages' },
  { path: 'encadreur/stagiaires/:id', loadComponent: () => import('./encadreur/fiche-stagiaire.component').then((m) => m.FicheStagiaireComponent), canActivate: [encadreurGuard], title: 'Fiche stagiaire — Gestion des stages' },
  { path: 'encadreur/taches', loadComponent: () => import('./encadreur/encadreur-pages.component').then((m) => m.EncadreurTachesComponent), canActivate: [encadreurGuard], title: 'Tâches — Gestion des stages' },
  { path: 'encadreur/livrables', loadComponent: () => import('./encadreur/encadreur-pages.component').then((m) => m.EncadreurLivrablesComponent), canActivate: [encadreurGuard], title: 'Livrables — Gestion des stages' },
  { path: 'encadreur/evaluations', loadComponent: () => import('./encadreur/encadreur-pages.component').then((m) => m.EncadreurEvaluationsComponent), canActivate: [encadreurGuard], title: 'Évaluations — Gestion des stages' },
  { path: 'encadreur/sujets', loadComponent: () => import('./encadreur/encadreur-pages.component').then((m) => m.EncadreurSujetsComponent), canActivate: [encadreurGuard], title: 'Sujets — Gestion des stages' },
  { path: 'encadreur/reunions', loadComponent: () => import('./encadreur/encadreur-pages.component').then((m) => m.EncadreurReunionsComponent), canActivate: [encadreurGuard], title: 'Réunions — Gestion des stages' },
  { path: 'encadreur/messages', loadComponent: () => import('./messagerie/messagerie.component').then((m) => m.MessagerieComponent), canActivate: [encadreurGuard], title: 'Messagerie — Gestion des stages' },

  // ======================= Espace stagiaire =======================
  { path: 'stagiaire/taches', loadComponent: () => import('./stagiaire/stagiaire-pages.component').then((m) => m.StagiaireTachesComponent), canActivate: [stagiaireGuard], title: 'Mes tâches — Gestion des stages' },
  { path: 'stagiaire/livrables', loadComponent: () => import('./stagiaire/stagiaire-pages.component').then((m) => m.StagiaireLivrablesComponent), canActivate: [stagiaireGuard], title: 'Mes livrables — Gestion des stages' },
  { path: 'stagiaire/evaluations', loadComponent: () => import('./stagiaire/stagiaire-pages.component').then((m) => m.StagiaireEvaluationsComponent), canActivate: [stagiaireGuard], title: 'Mes évaluations — Gestion des stages' },
  { path: 'stagiaire/reunions', loadComponent: () => import('./stagiaire/stagiaire-pages.component').then((m) => m.StagiaireReunionsComponent), canActivate: [stagiaireGuard], title: 'Réunions — Gestion des stages' },
  { path: 'stagiaire/messages', loadComponent: () => import('./messagerie/messagerie.component').then((m) => m.MessagerieComponent), canActivate: [stagiaireGuard], title: 'Messagerie — Gestion des stages' },

  // ======================= Administration =======================
  { path: 'affectations', loadComponent: () => import('./admin/admin-pages.component').then((m) => m.AffectationsComponent), canActivate: [adminGuard], title: 'Affectations — Gestion des stages' },
  { path: 'supervision', loadComponent: () => import('./admin/admin-pages.component').then((m) => m.SupervisionComponent), canActivate: [adminGuard], title: 'Suivi des stages — Gestion des stages' },
  { path: 'evaluations', loadComponent: () => import('./admin/admin-pages.component').then((m) => m.EvaluationsAdminComponent), canActivate: [adminGuard], title: 'Évaluations — Gestion des stages' },
  { path: 'journal', loadComponent: () => import('./admin/admin-pages.component').then((m) => m.JournalComponent), canActivate: [adminGuard], title: "Journal d'activité — Gestion des stages" },
  { path: 'messages', loadComponent: () => import('./messagerie/messagerie.component').then((m) => m.MessagerieComponent), canActivate: [adminGuard], title: 'Messagerie — Gestion des stages' },

  // Tableau de bord administrateur (statistiques et graphiques)
  { path: 'tableau-de-bord', component: TableauDeBordComponent, canActivate: [adminGuard], title: 'Tableau de bord — Gestion des stages' },

  { path: 'inscriptions', component: InscriptionsAdminComponent, canActivate: [adminGuard], title: 'Inscriptions — Gestion des stages' },
  { path: 'rapports', component: RapportsComponent, canActivate: [adminGuard], title: 'Livrables — Gestion des stages' },

  // Analyses des CV (Gemini) : liste des analyses, détail et recommandations d'un stagiaire
  {
    path: 'assistant-ia',
    component: AssistantIaComponent,
    canActivate: [adminGuard],
    title: 'Analyses IA — Gestion des stages',
  },

  // Dashboard stagiaire
  { path: 'dashboard', component: DashboardComponent, canActivate: [stagiaireGuard], title: 'Mon espace — Gestion des stages' },

  // Gestion des stagiaires
  { path: 'stagiaires', component: StagiairesComponent, canActivate: [adminGuard], title: 'Stagiaires — Gestion des stages' },

  { path: 'stagiaires/ajouter', component: StagiaireFormComponent, canActivate: [adminGuard], title: 'Ajouter un stagiaire — Gestion des stages' },

  { path: 'stagiaires/modifier/:id', component: StagiaireFormComponent, canActivate: [adminGuard], title: 'Modifier un stagiaire — Gestion des stages' },

  { path: 'stagiaires/:id/encadreurs', component: StagiaireEncadreursComponent, canActivate: [adminGuard], title: 'Encadrement — Gestion des stages' },

  // Gestion des encadreurs
  { path: 'encadreurs', component: EncadreursComponent, canActivate: [adminGuard], title: 'Encadreurs — Gestion des stages' },

  { path: 'encadreurs/ajouter', component: EncadreurFormComponent, canActivate: [adminGuard], title: 'Ajouter un encadreur — Gestion des stages' },

  { path: 'encadreurs/modifier/:id', component: EncadreurFormComponent, canActivate: [adminGuard], title: 'Modifier un encadreur — Gestion des stages' },

  // Gestion des sujets
  { path: 'sujets', component: SujetsComponent, canActivate: [adminGuard], title: 'Sujets de stage — Gestion des stages' },

  { path: 'sujets/ajouter', component: SujetFormComponent, canActivate: [adminGuard], title: 'Ajouter un sujet — Gestion des stages' },

  { path: 'sujets/modifier/:id', component: SujetFormComponent, canActivate: [adminGuard], title: 'Modifier un sujet — Gestion des stages' },

  // Gestion des filières
  { path: 'filieres', component: FilieresComponent, canActivate: [adminGuard], title: 'Filières — Gestion des stages' },

  { path: 'filieres/ajouter', component: FiliereFormComponent, canActivate: [adminGuard], title: 'Ajouter une filière — Gestion des stages' },

  { path: 'filieres/modifier/:id', component: FiliereFormComponent, canActivate: [adminGuard], title: 'Modifier une filière — Gestion des stages' },

  // Mon compte (profil, mot de passe, question de sécurité) — trois rôles
  {
    path: 'mon-compte',
    component: MonCompteComponent,
    canActivate: [authGuard],
    title: 'Mon compte — Gestion des stages',
  },

  // Route inconnue
  {
    path: '**',
    loadComponent: () => import('./not-found/not-found.component').then((m) => m.NotFoundComponent),
    title: 'Page introuvable — Gestion des stages',
  }

];
