import { CommonModule } from '@angular/common';
import { Component, computed } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { DataService } from '../services/data.service';
import { IconComponent } from '../ui/icon.component';

/** Page d'accueil publique : présentation de la plateforme et vidéo. */
@Component({
  selector: 'app-accueil',
  standalone: true,
  imports: [IconComponent, CommonModule, RouterLink],
  templateUrl: './accueil.component.html',
  styleUrl: './accueil.component.css',
})
export class AccueilComponent {
  constructor(public auth: AuthService, public data: DataService) {}

  espace = computed(() => (this.auth.role() === 'admin' ? '/tableau-de-bord' : '/dashboard'));

  readonly fonctionnalites = [
    { icone: 'send', titre: 'Candidature en ligne', texte: 'Le stagiaire dépose sa demande et son CV ; l\'administrateur l\'accepte ou la refuse en un clic.' },
    { icone: 'sparkles', titre: 'Analyse du CV par Gemini', texte: 'L\'IA Google Gemini identifie les compétences, les expériences et les formations du CV.' },
    { icone: 'target', titre: 'Top 5 des sujets', texte: 'Chaque sujet disponible est évalué : score de compatibilité explicable et justification.' },
    { icone: 'network', titre: 'Encadrement', texte: 'Attribution des sujets et des encadreurs, toujours validée par un administrateur.' },
    { icone: 'cloud-upload', titre: 'Livrables', texte: 'Dépôt du rapport et du projet en fin de stage, stockés de façon privée.' },
    { icone: 'trending-up', titre: 'Tableaux de bord', texte: 'Indicateurs, graphiques et export CSV pour piloter toute la promotion.' },
  ];

  // Aperçu illustratif de la carte de recommandations (héros)
  readonly apercu = [
    { titre: 'Application web de gestion des stages', score: 91, classe: 's-fort' },
    { titre: 'Tableau de bord de suivi des ventes', score: 78, classe: 's-fort' },
    { titre: 'API REST pour une application mobile', score: 64, classe: 's-moyen' },
  ];

  readonly etapesIa = [
    { icone: 'file-up', titre: 'Dépôt du CV', texte: 'PDF ou DOCX, vérifié et stocké dans un dossier privé.' },
    { icone: 'lock-keyhole', titre: 'Anonymisation', texte: 'Texte extrait côté serveur ; nom, email, téléphone et adresse masqués.' },
    { icone: 'cpu', titre: 'Analyse Gemini', texte: 'Gemini extrait compétences, expériences et formations ; la réponse JSON est validée.' },
    { icone: 'database-zap', titre: 'Comparaison', texte: 'Le profil est confronté aux sujets disponibles de la base MySQL.' },
    { icone: 'trophy', titre: 'Recommandations', texte: '5 sujets classés par score explicite, avec compétences communes et manquantes.' },
  ];
}
