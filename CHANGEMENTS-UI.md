# Refonte UI/UX — Gestion des stages (décembre 2026)

Refonte graphique complète du frontend Angular 17. **Aucune modification** du backend PHP,
des routes API, de l'authentification, des permissions, de la base de données ni de l'intégration Gemini.
Les 266 assertions des tests backend (`php backend/tests/run.php`) passent toujours.

## Design system (`frontend/src/styles/`)
| Fichier | Contenu |
|---|---|
| `tokens.css` | Palette imposée (#0F172A, #4F46E5, #8B5CF6, #14B8A6, #F8FAFC, #10B981, #EF4444), thème clair + thème sombre « bleu nuit », typographie, rayons, ombres, espacements, durées d'animation, couleurs des graphiques |
| `base.css` | Réinitialisation, typographie (Inter + Plus Jakarta Sans), animations (fade, slide, scale, shimmer), `prefers-reduced-motion`, utilitaires |
| `layout.css` | Pages, en-têtes, grilles |
| `components.css` | Boutons, cartes, indicateurs, tableaux, formulaires, badges, alertes, toasts, modales, menus déroulants, onglets, progression, squelettes, états vides, infobulles |
| `shell.css` | Barre latérale rétractable, barre supérieure, recherche globale, pages publiques |
| `features.css` | Authentification, héros, frise du stage, interface IA (Gemini), Kanban, calendrier, messagerie, évaluations… |
| `responsive.css` | Portables, tablettes (barre latérale en tiroir), smartphones (tableaux en cartes, grilles réorganisées) |

Les contrastes texte respectent WCAG AA (couleurs « texte » assombries, couleurs « solid » pour les aplats).

## Composants Angular ajoutés (`frontend/src/app/ui/`)
- `icon.component.ts` + `icons.registry.ts` — icônes **Lucide** en SVG inline (`<app-icon name="graduation-cap">`), seules les icônes utilisées sont embarquées
- `logo.component.ts` — logo vectoriel
- `navigation.ts` — menus par rôle (LayoutDashboard, GraduationCap, Users, BookOpen, FolderOpen, Sparkles, ChartNoAxesCombined, CalendarDays, CircleUser…)
- `command-palette.component.ts` — recherche globale **Ctrl/⌘ + K** (pages, stagiaires, encadreurs, sujets déjà chargés — aucune donnée fictive)
- `skeleton.component.ts` — squelettes de chargement (stats, cartes, tableau, liste, graphique, page)
- `empty-state.component.ts` — états vides illustrés
- `auth-illustration.component.ts` — illustration SVG éducation / stages de la connexion
- `responsive-tables.service.ts` — tableaux transformés en cartes « libellé : valeur » sur mobile, sans modifier les gabarits
- `services/theme.service.ts` — thèmes clair / sombre / système, sauvegarde `localStorage`, transition douce
- `not-found/not-found.component.ts` — page 404

## Pages retravaillées
- **Coquille** : barre latérale rétractable (mémorisée), catégories, indicateur actif animé, badges, profil + déconnexion ; barre supérieure avec titre, fil d'Ariane, recherche, notifications, thème, menu profil (Clair / Sombre / Auto).
- **Connexion** : deux colonnes, illustration SVG, icônes dans les champs, affichage du mot de passe, messages de validation, animation d'apparition, version mobile.
- **Dashboard administrateur** : bienvenue personnalisée, raccourcis, indicateurs (étudiants, encadreurs, sujets, stages en cours / terminés), graphiques, activité, tableau.
- **Dashboard encadreur** : cartes stagiaires (avatar, sujet, statut, barre de progression), graphiques, validations, échéances.
- **Dashboard stagiaire** : bienvenue, « prochaine action » calculée depuis les vraies données, frise de suivi du stage, carte d'accès à l'IA.
- **IA (Gemini)** : bandeau dégradé indigo / violet, icônes Sparkles, bordures dégradées, étapes de chargement animées, cartes de recommandation.
- Toutes les autres pages bénéficient du design system (icônes Lucide, composants, thème sombre, responsive).

## Dépendances
- Ajoutées : `lucide` (icônes SVG, sans dépendance Angular → compatible Angular 17), `@fontsource-variable/inter`, `@fontsource-variable/plus-jakarta-sans`.
- Retirées : `bootstrap-icons`, `@fontsource/dm-sans`.
- `lucide-angular` est déprécié et `@lucide/angular` utilise une syntaxe Angular 18+ (`@let`) : ils n'ont pas été retenus.

## Correctif au passage
- Les URL commençant par `/inscription` (ex. `/inscriptions`) étaient traitées comme pages publiques : la page admin « Inscriptions » s'affichait sans barre latérale. Corrigé (comparaison par segment).
- Une adresse inconnue affiche désormais une page 404 au lieu d'une redirection silencieuse vers l'accueil.

## Installation
```bash
cd frontend
npm install
npm start
```
