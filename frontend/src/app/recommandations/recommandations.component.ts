import { CommonModule } from '@angular/common';
import { Component, EventEmitter, Input, OnDestroy, OnInit, Output, computed, signal } from '@angular/core';
import { ChartConfiguration } from 'chart.js/auto';
import { DetailsScore, RecommandationSujet, ResultatRecommandation } from '../models/recommandation.model';
import { DataService } from '../services/data.service';
import { NotificationService } from '../services/notification.service';
import { ChartComponent, COULEURS } from '../shared/chart.component';
import { libelleScore, niveauScore } from '../shared/format';
import { IconComponent } from '../ui/icon.component';

type EtatSujet = 'disponible' | 'attribue_ici' | 'attribue_ailleurs' | 'supprime';

interface Carte extends RecommandationSujet {
  etat: EtatSujet;
  description: string;
}

const ETAPES = [
  'Vérification du CV et extraction du texte',
  'Masquage des données personnelles',
  'Analyse du profil par Gemini',
  'Score de chaque sujet par le réseau de neurones',
  'Explication des recommandations par Gemini',
];

/**
 * Analyse du CV (Gemini) et recommandation des 5 sujets les plus adaptés (score prédit par le réseau de neurones).
 * Seul le backend PHP appelle Gemini (la clé API n'est jamais dans Angular) ; le texte du CV
 * est anonymisé avant l'envoi.
 *
 * Sont affichés : le profil (compétences avec niveau et preuve, expériences, formations),
 * puis pour chaque sujet un score de compatibilité explicable (3 critères notés par Gemini,
 * combinés par une formule calculée sur le serveur) et sa justification.
 * Les anciennes analyses (CNN, ancien moteur) restent consultables telles qu'enregistrées.
 */
@Component({
  selector: 'app-recommandations',
  standalone: true,
  imports: [IconComponent, CommonModule, ChartComponent],
  templateUrl: './recommandations.component.html',
})
export class RecommandationsComponent implements OnInit, OnDestroy {
  @Input({ required: true }) stagiaireId!: number;
  // Vrai côté administrateur : bouton « Attribuer »
  @Input() peutAssigner = false;
  // Vrai dans l'espace stagiaire (textes adaptés)
  @Input() modeStagiaire = false;
  // Émis après une nouvelle analyse réussie (mise à jour des listes)
  @Output() analyseTerminee = new EventEmitter<ResultatRecommandation>();

  chargementInitial = signal(true);
  analyseEnCours = signal(false);
  etape = signal(0);
  erreur = signal('');
  resultat = signal<ResultatRecommandation | null>(null);
  profilOuvert = signal(false);

  readonly etapes = ETAPES;
  private minuteur?: ReturnType<typeof setInterval>;

  constructor(public data: DataService, private ns: NotificationService) {}

  async ngOnInit(): Promise<void> {
    try {
      this.resultat.set(await this.data.derniereAnalyse(this.stagiaireId));
    } catch (e) {
      this.erreur.set(this.data.messageErreur(e, 'Impossible de charger la dernière analyse.'));
    } finally {
      this.chargementInitial.set(false);
    }
  }

  ngOnDestroy(): void {
    clearInterval(this.minuteur);
  }

  stagiaire = computed(() => this.data.getStagiaire(this.stagiaireId));
  aUnCv = computed(() => !!this.stagiaire()?.cv);

  cartes = computed<Carte[]>(() => {
    const res = this.resultat();
    if (!res) {
      return [];
    }
    return res.recommandations.map((r) => {
      const sujet = r.sujetId !== null ? this.data.getSujet(r.sujetId) : undefined;
      let etat: EtatSujet = 'supprime';
      if (sujet) {
        etat = sujet.stagiaireId === null ? 'disponible' : sujet.stagiaireId === this.stagiaireId ? 'attribue_ici' : 'attribue_ailleurs';
      } else if (r.sujetId !== null && !this.peutAssigner) {
        // côté stagiaire, un sujet attribué à quelqu'un d'autre n'est plus visible
        etat = 'attribue_ailleurs';
      }
      return { ...r, etat, description: sujet?.description ?? '' };
    });
  });

  // Probabilités Softmax de l'ancien CNN (analyses historiques uniquement)
  probabilites = computed<ChartConfiguration<'bar'> | null>(() => {
    const cnn = this.resultat()?.cnn;
    if (!cnn || !cnn.entraine || cnn.probabilites.length === 0) {
      return null;
    }
    return {
      type: 'bar',
      data: {
        labels: cnn.probabilites.map((p) => p.libelle),
        datasets: [{
          label: 'Probabilité (%)',
          data: cnn.probabilites.map((p) => Math.round(p.probabilite * 1000) / 10),
          backgroundColor: cnn.probabilites.map((p) => (p.classe === cnn.classePredite ? COULEURS.marine : COULEURS.bleu)),
          borderRadius: 4,
          maxBarThickness: 20,
        }],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: { min: 0, max: 100, ticks: { callback: (v: string | number) => v + ' %' }, grid: { color: 'rgba(100, 116, 139, 0.14)' } },
          y: { grid: { display: false } },
        },
        plugins: { legend: { display: false } },
      },
    };
  });

  // Radar : niveaux des compétences (analyses Gemini et historiques)
  radar = computed<ChartConfiguration<'radar'> | null>(() => {
    const res = this.resultat();
    if (!res || res.moteur === 'cnn' || res.competences.length < 3) {
      return null;
    }
    return {
      type: 'radar',
      data: {
        labels: res.competences.map((c) => c.nom),
        datasets: [{
          label: 'Niveau estimé',
          data: res.competences.map((c) => c.niveau),
          backgroundColor: 'rgba(37, 99, 235, 0.14)',
          borderColor: COULEURS.marine,
          borderWidth: 2,
          pointBackgroundColor: COULEURS.marine,
          pointBorderColor: '#fff',
          pointRadius: 4,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          r: {
            min: 0, max: 100,
            ticks: { stepSize: 25, backdropColor: 'transparent', display: false },
            grid: { color: 'rgba(100, 116, 139, 0.18)' },
            angleLines: { color: 'rgba(100, 116, 139, 0.18)' },
            pointLabels: { font: { size: 11, weight: 600 } },
          },
        },
        plugins: { legend: { display: false } },
      },
    };
  });

  // Barres horizontales : compatibilité de chaque sujet recommandé
  barres = computed<ChartConfiguration<'bar'> | null>(() => {
    const cartes = this.cartes();
    if (cartes.length === 0) {
      return null;
    }
    return {
      type: 'bar',
      data: {
        labels: cartes.map((c) => (c.sujetTitre.length > 30 ? c.sujetTitre.slice(0, 29) + '…' : c.sujetTitre)),
        datasets: [{
          label: 'Compatibilité (%)',
          data: cartes.map((c) => c.score),
          backgroundColor: cartes.map((_, i) => (i === 0 ? COULEURS.marine : COULEURS.bleu)),
          borderRadius: 4,
          maxBarThickness: 22,
        }],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: { min: 0, max: 100, ticks: { callback: (v: string | number) => v + ' %' }, grid: { color: 'rgba(100, 116, 139, 0.14)' } },
          y: { grid: { display: false } },
        },
        plugins: { legend: { display: false } },
      },
    };
  });

  niveauClasse = niveauScore;
  libelleScore = libelleScore;

  pct(valeur: number | null | undefined): number {
    return Math.round((valeur ?? 0) * 100);
  }

  libelleRendu(rendu: string): string {
    return rendu === 'libreoffice' ? 'DOCX converti par LibreOffice' : rendu === 'simplifie' ? 'DOCX, rendu simplifié' : 'PDF';
  }

  /** Décomposition lisible du score : « 0,6 × 80 + 0,25 × 60 + 0,15 × 90 = 77 % ». */
  formule(d: DetailsScore, score: number): string {
    if (d.moteur === 'hybride' && d.criteres) {
      // Analyse hybride : critères calculés par le serveur, score prédit par le réseau de neurones
      return `Réseau de neurones (compétences ${d.criteres.competences}, expérience ${d.criteres.experience}, formation ${d.criteres.formation}) → ${score} %`
        + (d.nbExigences > 0 ? ` · ${d.nbCommunes}/${d.nbExigences} compétences exigées présentes` : '');
    }
    if (d.criteres && d.poids) {
      const v = (n: number) => String(n).replace('.', ',');
      return `${v(d.poids.competences)} × ${d.criteres.competences} (compétences) + ${v(d.poids.experience)} × ${d.criteres.experience} (expérience) + `
        + `${v(d.poids.formation)} × ${d.criteres.formation} (formation) = ${score} %`
        + (d.nbExigences > 0 ? ` · ${d.nbCommunes}/${d.nbExigences} compétences exigées présentes` : '');
    }
    if (d.nbExigences === 0) {
      return 'Aucune exigence reconnue dans la description du sujet.';
    }
    if (d.adequationDomaine === null || d.adequationDomaine === undefined) {
      return `Couverture ${d.nbCommunes}/${d.nbExigences} = ${this.pct(d.couverture)} % → score ${score} % (CNN non utilisé)`;
    }
    const pc = String(d.poidsCompetences).replace('.', ',');
    const pd = String(d.poidsDomaine).replace('.', ',');
    return `${pc} × ${this.pct(d.couverture)} % (couverture ${d.nbCommunes}/${d.nbExigences}) + ${pd} × ${d.adequationDomaine * 100} % (domaine CNN) = ${score} %`;
  }

  async analyser(forcer = false): Promise<void> {
    this.analyseEnCours.set(true);
    this.erreur.set('');
    this.etape.set(0);
    clearInterval(this.minuteur);
    this.minuteur = setInterval(() => this.etape.update((e) => Math.min(e + 1, ETAPES.length - 1)), 1800);

    try {
      const res = await this.data.recommanderSujets(this.stagiaireId, forcer);
      this.resultat.set(res);
      this.analyseTerminee.emit(res);
      if (res.message) {
        this.ns.info('Analyse terminée', res.message);
      } else {
        this.ns.succes('Analyse terminée', `${res.recommandations.length} sujet(s) recommandé(s).`);
      }
    } catch (error) {
      const msg = this.data.messageErreur(error, "L'analyse a échoué. Réessayez plus tard.");
      this.erreur.set(msg);
      this.ns.erreur('Analyse impossible', msg);
    } finally {
      clearInterval(this.minuteur);
      this.analyseEnCours.set(false);
    }
  }

  async attribuer(carte: Carte): Promise<void> {
    if (carte.sujetId === null) {
      return;
    }
    const s = this.stagiaire();
    const ok = await this.ns.confirmer(
      'Attribuer ce sujet ?',
      `« ${carte.sujetTitre} » sera attribué à ${s ? s.prenom + ' ' + s.nom : 'ce stagiaire'} (compatibilité ${carte.score} %).`,
      { confirmer: 'Attribuer' }
    );
    if (!ok) {
      return;
    }
    try {
      await this.data.assignerSujet(carte.sujetId, this.stagiaireId);
      this.ns.succes('Sujet attribué', carte.sujetTitre);
    } catch (e) {
      this.ns.erreur('Attribution impossible', this.data.messageErreur(e));
    }
  }
}
