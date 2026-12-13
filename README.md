# Plateforme intelligente de gestion et de suivi des stages

Angular 17 · PHP 8 natif (MVC, API REST) · MySQL/MariaDB · IA hybride : Google Gemini (API, appelée par le backend PHP) + réseau de neurones TensorFlow / Keras (microservice Python `mlservice/`)

La plateforme gère tout le cycle d'un stage pour **trois acteurs** :

| Acteur | Rôle |
|---|---|
| **Administrateur** | Valide les inscriptions, crée et active les comptes encadreurs, affecte les stagiaires (plusieurs par encadreur), attribue les sujets, valide les sujets proposés, supervise l'avancement, les évaluations, la charge des encadreurs et le journal de sécurité. |
| **Encadreur** | Suit uniquement **ses** stagiaires : tâches (Kanban + chronologie), validation des livrables versionnés, évaluations sur 8 critères avec fiche PDF, réunions, messagerie, étapes et recommandations pédagogiques, compétences issues de l'analyse du CV. |
| **Stagiaire** | Dépose son CV (analyse par Gemini + recommandation de sujets), réalise et soumet ses tâches, dépose de nouvelles versions de ses livrables, consulte ses évaluations publiées, ses réunions, ses notifications et échange avec son encadreur. |

Toutes les données affichées proviennent de MySQL via l'API : aucune donnée fictive n'est intégrée aux interfaces.

```
stage-gemini/
├── backend/          API REST PHP (MVC + Services + Middlewares)
└── frontend/         Application Angular 17 (composants standalone, chargement différé)
```

---

## 1. Architecture

### 1.1 Architecture globale

```mermaid
flowchart LR
    A[Navigateur<br/>Angular 17] -- "HTTPS/JSON<br/>cookie de session + X-CSRF-Token" --> B[Apache<br/>backend/.htaccess]
    B --> C[public/index.php<br/>Front Controller]
    C --> D[Router + Middlewares<br/>auth · csrf · role · acces.stagiaire · limite]
    D --> E[Controllers]
    E --> F[Services<br/>métier, IA, fichiers, notifications]
    E --> G[Models<br/>PDO, requêtes préparées]
    F --> G
    G --> H[(MySQL / MariaDB)]
    F -- "HTTPS<br/>x-goog-api-key (clé côté serveur)" --> I[API Google Gemini<br/>generateContent]
    F --> J[(storage/uploads<br/>fichiers privés)]
```

### 1.2 Architecture MVC du backend

| Couche | Dossier | Responsabilité |
|---|---|---|
| **Front Controller** | `public/index.php` | Point d'entrée unique, en-têtes de sécurité, conversion des erreurs en JSON |
| **Core** | `app/Core` | `Router`, `Request`, `Response`, `Database` (PDO), `Session`, `Controller`, `Model`, `Config`, `Env`, `Logger`, `HttpException` |
| **Middlewares** | `app/Middlewares` | Authentification, RBAC, CSRF, limitation des requêtes, droits sur la ressource stagiaire (anti-IDOR) |
| **Controllers** | `app/Controllers` | Réception HTTP, validation, appel des services/modèles, réponse JSON |
| **Services** | `app/Services` | Logique métier : authentification, jetons, progression, évaluations + PDF, fichiers, notifications, journal, contrôle d'accès, **Gemini et recommandation** |
| **Models** | `app/Models` | Accès aux tables, requêtes préparées, format API |
| **Validators** | `app/Validators` | Validation et typage des entrées (`required|string|max:200`…) |
| **Vue** | `frontend/` | Angular est la couche présentation (aucune vue PHP) |

### 1.3 Structure des dossiers

```
backend/
├── app/
│   ├── Controllers/   Admin, Affectation, Auth, Compte, Dashboard, Encadreur, Evaluation, Fichier,
│   │                  Filiere, Livrable, Message, Notification, Recommandation, Reunion, Stagiaire, Sujet, Tache
│   ├── Core/          App, Router, Request, Response, Database, Session, Controller, Model, Config, Env, Logger
│   ├── Middlewares/   Auth, Role, Csrf, RateLimit, StagiaireAccess
│   ├── Models/        Admin, Stagiaire, Encadreur, Filiere, Affectation, Sujet, SujetEtape, Tache, TacheCommentaire,
│   │                  Livrable, Evaluation, Message, Reunion, Notification, HistoriqueActivite, Utilisateur
│   ├── Services/      AuthService, PasswordService, TokenService, QuestionSecuriteService, AccessControl,
│   │                  RateLimiter, FileService, ProgressionService, EvaluationService, NotificationService,
│   │                  Journal, MailService, GeminiService, RecommandationService, CvTextExtractor (+ exceptions)
│   ├── Support/       PdfDocument (générateur PDF sans dépendance), SqlSplitter
│   └── Validators/    Validator
├── bin/               migrate.php, creer-admin.php, hacher-mots-de-passe.php
├── config/            app, database, session, cors, gemini, mail
├── database/
│   ├── migrations/    4 migrations SQL non destructives
│   └── legacy/        anciens schema.sql et migrations (référence)
├── public/            index.php + .htaccess (seul dossier exposé)
├── routes/api.php     déclaration de toutes les routes
├── storage/uploads    fichiers privés (CV, livrables, pièces jointes)
├── storage/logs       journal technique (app.log)
├── tests/             tests unitaires + parcours HTTP de bout en bout
├── vendor/            dépendances Composer (incluses)
├── .env.example · composer.json
```

Côté Angular, les nouveaux écrans sont dans `encadreur/`, `stagiaire/`, `admin/`, `messagerie/`, `activer-compte/` et les composants réutilisables dans `shared/` (Kanban, chronologie, calendrier, livrables, évaluations, réunions, notifications, modale, anneau de progression).

### 1.4 Diagramme de cas d'utilisation

```mermaid
flowchart LR
    ADM((Administrateur))
    ENC((Encadreur))
    STA((Stagiaire))
    subgraph Plateforme
      UC1[Se connecter / mot de passe oublié]
      UC2[Valider les inscriptions]
      UC3[Créer, activer, désactiver un encadreur]
      UC4[Affecter / réaffecter des stagiaires]
      UC5[Gérer et valider les sujets]
      UC6[Superviser stages, évaluations, journal]
      UC7[Proposer un sujet, définir les étapes]
      UC8[Créer, valider des tâches]
      UC9[Valider / refuser des livrables]
      UC10[Évaluer et exporter la fiche PDF]
      UC11[Planifier des réunions]
      UC12[Messagerie et notifications]
      UC13[Déposer CV et analyse Gemini]
      UC14[Soumettre tâches et livrables]
      UC15[Consulter évaluations publiées]
    end
    ADM --- UC1 & UC2 & UC3 & UC4 & UC5 & UC6 & UC12
    ENC --- UC1 & UC7 & UC8 & UC9 & UC10 & UC11 & UC12
    STA --- UC1 & UC13 & UC14 & UC15 & UC12
```

### 1.5 Diagramme de classes (simplifié)

```mermaid
classDiagram
    class Stagiaire { id; nom; prenom; email; statut; cv; dateDebutStage; dateFinStage; statutStage }
    class Encadreur { id; nom; prenom; email; fonction; actif; capaciteMax; peutVoirAnalyses; peutProposerSujets }
    class Admin { id; username }
    class Filiere { id; nom; niveau }
    class Affectation { id; dateDebut; dateFin; motifFin }
    class Sujet { id; titre; description; objectifs; competencesRequises; statutValidation }
    class SujetEtape { id; ordre; titre }
    class Tache { id; titre; priorite; statut; dateLimite }
    class TacheCommentaire { id; type; contenu }
    class Livrable { id; type; version; statut; justification }
    class Evaluation { id; type; 8 criteres; noteGlobale; publiee }
    class Reunion { id; titre; debut; dureeMinutes; lienVisio; statut; compteRendu }
    class Message { id; contenu; pieceJointe; luLe }
    class Notification { id; type; titre; lien; luLe }
    class CvAnalyse { id; modele; profilJson }
    Filiere "1" -- "*" Stagiaire
    Stagiaire "1" -- "*" Affectation
    Encadreur "1" -- "*" Affectation
    Filiere "0..1" -- "*" Sujet
    Stagiaire "0..1" -- "*" Sujet : attribué
    Encadreur "0..1" -- "*" Sujet : propose
    Sujet "1" -- "*" SujetEtape
    Stagiaire "1" -- "*" Tache
    SujetEtape "0..1" -- "*" Tache
    Tache "1" -- "*" TacheCommentaire
    Stagiaire "1" -- "*" Livrable
    Stagiaire "1" -- "*" Evaluation
    Encadreur "1" -- "*" Evaluation
    Encadreur "1" -- "*" Reunion
    Stagiaire "1" -- "*" Reunion
    Stagiaire "1" -- "*" CvAnalyse
```

### 1.6 Schéma relationnel

```mermaid
erDiagram
    FILIERES ||--o{ STAGIAIRES : "filiere_id (CASCADE)"
    STAGIAIRES ||--o{ AFFECTATIONS : "stagiaire_id (CASCADE)"
    ENCADREURS ||--o{ AFFECTATIONS : "encadreur_id (CASCADE)"
    ADMINS |o--o{ AFFECTATIONS : "affecte_par (SET NULL)"
    FILIERES |o--o{ SUJETS : "filiere_id (SET NULL)"
    STAGIAIRES |o--o{ SUJETS : "stagiaire_id (SET NULL)"
    ENCADREURS |o--o{ SUJETS : "propose_par (SET NULL)"
    SUJETS ||--o{ SUJET_ETAPES : "CASCADE"
    STAGIAIRES ||--o{ TACHES : "CASCADE"
    SUJET_ETAPES |o--o{ TACHES : "etape_id (SET NULL)"
    TACHES ||--o{ TACHE_COMMENTAIRES : "CASCADE"
    STAGIAIRES ||--o{ LIVRABLES : "CASCADE"
    STAGIAIRES ||--o{ EVALUATIONS : "CASCADE"
    ENCADREURS |o--o{ EVALUATIONS : "SET NULL"
    STAGIAIRES ||--o{ REUNIONS : "CASCADE"
    ENCADREURS ||--o{ REUNIONS : "CASCADE"
    STAGIAIRES ||--o{ CV_ANALYSES : "CASCADE"
    CV_ANALYSES ||--o{ RECOMMANDATIONS_SUJETS : "CASCADE"
    ENCADREURS ||--o{ JETONS_ENCADREURS : "CASCADE"
    STAGIAIRES |o--o{ HISTORIQUE_ACTIVITES : "SET NULL"
```

Points clés de la conception :

- **`affectations`** remplace `encadreurs.stagiaire_id` (un seul stagiaire par encadreur, sans historique). Relation N:N historisée ; `date_fin IS NULL` = affectation active ; la colonne générée `actif_cle` + l'index unique `(stagiaire_id, encadreur_id, actif_cle)` garantissent une seule affectation active par couple tout en conservant l'historique. L'ancienne colonne est **conservée** (obsolète, commentée) après reprise des données.
- `messages` et `notifications` référencent un participant par `(role, id)` (trois tables d'utilisateurs) ; l'intégrité est assurée par les services et les suppressions de comptes nettoient ces lignes.
- Les livrables sont **versionnés** : `(stagiaire_id, type, version)` unique ; `stagiaires.rapport` / `projet_zip` pointent toujours vers la dernière version (compatibilité).
- Toutes les nouvelles tables ont `created_at` / `updated_at`, des index sur les colonnes de recherche et des règles de suppression explicites.

---

## 2. API REST

Toutes les routes sont préfixées par `/api` et renvoient du JSON standard :

```json
{ "succes": true,  "data": { … }, "message": "…" }
{ "succes": false, "erreur": "Message lisible", "details": { "champ": "erreur" } }
```

Codes HTTP : 200, 201, 400, 401 (non connecté / compte désactivé), 403 (rôle ou ressource interdite), 404, 405, 409 (conflit), 413, 422 (validation), 429 (limitation), 500/503.

| Méthode | Route | Accès | Rôle |
|---|---|---|---|
| POST | `/auth/login` | public | Connexion (3 rôles) |
| POST | `/auth/logout` | connecté | Déconnexion (destruction de session) |
| GET | `/auth/me` | public | Restauration de la session + jeton CSRF |
| GET/POST | `/auth/activation/{token}` · `/auth/activation` | public | Activation d'un compte encadreur |
| POST | `/auth/recuperation/question` · `/auth/recuperation/verifier` · `/auth/reinitialisation` | public | Mot de passe oublié (question de sécurité, jeton unique) |
| GET/PUT | `/compte` · `/compte/mot-de-passe` · `/compte/question` · `/compte/profil` | connecté | Mon compte |
| GET | `/admin/dashboard` · `/stagiaire/dashboard` · `/encadreur/dashboard` | par rôle | Tableaux de bord |
| GET | `/encadreur/stagiaires` · `/encadreur/stagiaires/{id}` · `/encadreur/sujets` · `/encadreur/taches` · `/encadreur/livrables` · `/encadreur/evaluations` | encadreur | Espace encadreur (stagiaires affectés uniquement) |
| GET/POST/PUT/DELETE | `/filieres` | public / admin | Filières |
| GET/POST | `/stagiaires` · `/inscription` | admin / public | Stagiaires, inscription avec CV |
| GET/PUT/DELETE | `/stagiaires/{id}` | selon droits | Fiche stagiaire |
| PATCH | `/stagiaires/{id}/statut` · `/stagiaires/{id}/stage` | admin | Validation, dates et statut du stage |
| POST/GET | `/stagiaires/{id}/cv` · `/stagiaires/{id}/fichiers/{cv\|rapport\|projet}` | selon droits | CV et fichiers (téléchargement contrôlé) |
| GET/POST/PUT/PATCH/DELETE | `/encadreurs` · `/encadreurs/{id}` · `/{id}/activation` · `/{id}/permissions` · `/{id}/lien-activation` | admin | Comptes encadreurs |
| GET/POST/DELETE | `/affectations` · `/affectations/reaffectation` · `/affectations/{id}` | admin | Affectations multiples, réaffectation, historique |
| GET/POST/PUT/DELETE | `/sujets` · `/sujets/{id}` | selon rôle | Sujets (propositions des encadreurs) |
| PATCH/PUT | `/sujets/{id}/validation` · `/{id}/attribution` · `/{id}/etapes` · `/{id}/pedagogie` | admin / encadreur | Validation, attribution définitive, étapes, pédagogie |
| GET/POST | `/stagiaires/{id}/taches` | selon droits / encadreur | Tâches |
| GET/PATCH/DELETE | `/taches/{id}` | selon droits | Détail, modification, suppression |
| POST | `/taches/{id}/soumission` · `/taches/{id}/validation` | stagiaire / encadreur | Soumission, validation ou correction |
| GET/POST | `/taches/{id}/commentaires` | selon droits | Commentaires |
| GET | `/stagiaires/{id}/progression` · `/stagiaires/{id}/activites` | selon droits | Avancement, historique |
| GET/POST/PATCH | `/stagiaires/{id}/livrables` · `/livrables` · `/livrables/{id}/validation` · `/livrables/{id}/fichier` | selon droits | Livrables versionnés |
| GET/POST/PUT/PATCH/DELETE | `/stagiaires/{id}/evaluations` · `/evaluations/{id}` · `/{id}/publication` · `/{id}/pdf` · `/evaluations` | selon droits | Évaluations et fiche PDF |
| GET/POST | `/messages/contacts` · `/messages?role=&id=` · `/messages` · `/messages/non-lus` · `/messages/{id}/piece-jointe` | connecté | Messagerie |
| GET/POST/PUT/PATCH | `/reunions` · `/reunions/{id}` · `/{id}/annulation` · `/{id}/compte-rendu` | connecté / encadreur | Réunions |
| GET/PATCH | `/notifications` · `/notifications/{id}/lecture` · `/notifications/lecture` | connecté | Notifications |
| GET/POST | `/stagiaires/{id}/analyse` · `/stagiaires/{id}/competences` · `/analyses` | selon droits | Analyse Gemini, compétences, tableau des analyses |
| GET | `/admin/journal` · `/admin/supervision` · `/admin/charge-encadreurs` | admin | Supervision et journal |

La liste exacte (méthodes, middlewares) est dans `backend/routes/api.php`.

---

## 3. Authentification et sécurité

- **Sessions PHP** : cookie `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS, mode strict, expiration après 30 min d'inactivité et 8 h maximum, **identifiant régénéré à la connexion**.
- **Mots de passe** : `password_hash()` (Argon2id si disponible, sinon bcrypt) et `password_verify()` ; ré-hachage automatique ; les anciens mots de passe en clair sont migrés à la première connexion (`bin/hacher-mots-de-passe.php` pour tout migrer).
- **Encadreurs** : l'administrateur crée le compte (inactif) ; un **lien d'activation à usage unique** (72 h, seule l'empreinte SHA-256 est stockée) permet à l'encadreur de définir lui-même son mot de passe initial et sa question de sécurité. Désactivation = session invalidée immédiatement.
- **Mot de passe oublié** (stagiaires et encadreurs) : question de sécurité (réponse normalisée puis hachée), question « leurre » pour les emails inconnus (pas d'énumération), 5 essais / 30 min, jeton de réinitialisation unique de 15 min.
- **CSRF** : jeton de session exigé (`X-CSRF-Token`) sur toutes les écritures + contrôle de l'origine.
- **CORS restrictif** : liste blanche `ALLOWED_ORIGINS` (+ tout port de localhost uniquement si `ALLOW_LOCALHOST_ANY_PORT=true`, réservé au développement).
- **RBAC** : middleware `role:` sur chaque route ; **anti-IDOR** : `AccessControl` vérifie à chaque requête qu'un encadreur a une affectation **active** avec le stagiaire (tâches, livrables, fichiers, évaluations, réunions, messages, compétences) ; les tentatives refusées sont journalisées.
- **Limitation** : connexion (5 échecs/15 min par compte+IP, 30 par IP), inscription, récupération, dépôts de fichiers, messages, analyses Gemini (quota par heure et par utilisateur).
- **Fichiers** : extension autorisée, type MIME réel (`finfo`), signature binaire, contrôle des archives (bombe ZIP, DOCX), nom de stockage aléatoire, dossier `storage/uploads` jamais servi par Apache, `realpath` contre les traversées de répertoires, téléchargement uniquement via l'API après contrôle des droits.
- **XSS** : Angular échappe toutes les interpolations ; l'API répond en JSON avec `Content-Security-Policy: default-src 'none'`, `nosniff`, `X-Frame-Options`. Les liens de visioconférence sont limités à `http(s)://`.
- **SQL** : PDO, requêtes préparées natives (`ATTR_EMULATE_PREPARES=false`) ; noms de colonnes uniquement issus du code.
- **Journalisation** : table `historique_activites` (connexions, droits, affectations, accès refusés…) consultable par l'administrateur, et `storage/logs/app.log` pour les erreurs techniques. Les erreurs renvoyées au client ne contiennent aucun détail technique.
- **Secrets** : `backend/.env` (exclu de Git, inaccessible depuis le web).

Les guards Angular (`adminGuard`, `encadreurGuard`, `stagiaireGuard`) ne servent qu'à la navigation : la sécurité est appliquée par le serveur.

---

## 4. Intelligence artificielle hybride (Gemini + Deep Learning)

> Documentation complète : **[IA-HYBRIDE.md](IA-HYBRIDE.md)** · microservice : **[mlservice/README.md](mlservice/README.md)**

**Déroulement d'une analyse** (`app/Services/RecommandationService.php`) :

1. Le CV (PDF/DOCX) est lu **sur le serveur** (`CvTextExtractor`) ; un CV scanné sans texte est refusé avec un message clair, sans appel à Gemini.
2. **Anonymisation** avant tout envoi (`CvTextExtractor::anonymiser`) : nom et prénom du stagiaire, emails, téléphones, liens (LinkedIn, GitHub…), adresse, date et lieu de naissance, nationalité/CIN/passeport sont remplacés par des marqueurs `[… masqué]`.
3. **Gemini — profil** : JSON imposé par un `responseSchema` (compétences avec niveau et preuve, expériences, formations, langues…), validé par le serveur et mis en cache.
4. **Gemini — sujets** : exigences structurées de chaque sujet approuvé et libre de la filière (compétences, expériences attendues, formations attendues), mises en cache par sujet.
5. **PHP — critères** (`CompatibiliteService`) : taux de compatibilité des compétences, des expériences et de la formation, normalisés entre 0 et 1.
6. **Deep Learning — score** (`MlService` → `mlservice/app.py`) : MLP TensorFlow / Keras `3 → 8 (ReLU) → 2 (ReLU) → 1 (Sigmoid)` ; sujets classés par score décroissant, top 5 conservé. **Gemini ne produit jamais le score.**
7. **Gemini — explications** : justification de chaque recommandation, sans modification des scores.
8. Résultats enregistrés dans `cv_analyses` / `recommandations_sujets` (tables existantes). Les anciennes analyses restent consultables.

**Sécurité** : la clé `GEMINI_API_KEY` est stockée uniquement dans `backend/.env` (ignoré par git), envoyée dans l'en-tête `x-goog-api-key` (jamais dans l'URL ni les journaux) et n'est jamais transmise à Angular. Service de Deep Learning injoignable (503, vérifié avant d'appeler Gemini) ou réponse incohérente (502). Erreurs Gemini gérées : clé absente (503), clé invalide (502), quota Google dépassé (429), délai dépassé (504), panne ou réseau (503, une nouvelle tentative), réponse bloquée (422), JSON invalide ou tronqué (502). **Dans tous ces cas, rien n'est enregistré et aucun résultat fictif n'est affiché** : la dernière analyse valide reste visible.

---

## 5. Installation (XAMPP + MySQL)

### 5.1 Prérequis

| Outil | Version |
|---|---|
| XAMPP (Apache + **MariaDB** + PHP) | PHP 8.0+, MariaDB 10.3+ (fourni par XAMPP) |
| Node.js | 18.13+ (20 ou 22 recommandé) |
| Clé API Gemini | gratuite sur https://aistudio.google.com/apikey |

Dans `C:\xampp\php\php.ini`, activez `extension=curl`, `fileinfo`, `mbstring`, `zip`, `pdo_mysql`. Dans `C:\xampp\apache\conf\httpd.conf`, `mod_rewrite` doit être actif et `AllowOverride All` pour `htdocs`. Redémarrez Apache.

> Les migrations utilisent la syntaxe MariaDB (`ADD COLUMN IF NOT EXISTS`, `FOREIGN KEY IF NOT EXISTS`), celle de XAMPP. Avec MySQL 8, appliquez les mêmes instructions sans `IF NOT EXISTS`.

### 5.2 Backend

1. Placez le projet dans `C:\xampp\htdocs\stage\stage-gemini\` (l'API est alors sur `http://localhost/stage/stage-gemini/backend/api`). Autre emplacement : modifiez `API_PATH` dans `frontend/src/app/services/api.config.ts`.
2. Dépendances : le dossier `vendor/` est fourni. Pour le régénérer : `cd backend` puis `composer install`.
3. Configuration : copiez `backend/.env.example` en `backend/.env` et renseignez au minimum `DB_*` et **`GEMINI_API_KEY`** (votre clé Gemini). Un fichier `.env` reprenant vos anciens paramètres est déjà présent : il suffit d'y coller la clé. Ne mettez jamais cette clé dans Angular ni sur GitHub.
4. Démarrez Apache et MySQL, puis exécutez les migrations :
   ```
   cd C:\xampp\htdocs\stage\stage-gemini\backend
   C:\xampp\php\php.exe bin\migrate.php
   ```
   Base existante : vos données sont conservées (les affectations et livrables existants sont repris automatiquement). Base neuve : la base et toutes les tables sont créées. `php bin/migrate.php --statut` liste les migrations.
5. Compte administrateur :
   ```
   C:\xampp\php\php.exe bin\creer-admin.php admin
   ```

Sans Apache (développement) : `php -S 127.0.0.1:8000 -t public public/index.php` puis, dans `api.config.ts`, `API_PATH = ''` et `API_PORT = '8000'`.

### 5.3 Clé Gemini

1. Créez une clé sur https://aistudio.google.com/apikey.
2. Dans `backend/.env` : `GEMINI_API_KEY=votre_cle`. Le modèle se règle avec `GEMINI_MODEL` (par défaut `gemini-3.6-flash`).
3. Vérifiez dans *Analyses IA* (administrateur) que le bandeau « Google Gemini — modèle … » est vert, puis lancez une analyse.


### 5.4 Microservice Deep Learning (obligatoire pour les analyses de CV)

```bash
cd mlservice
pip install -r requirements.txt     # Python 3.10 à 3.12 (Windows : 3.11 64 bits)
python app.py                       # http://127.0.0.1:5000 — model.keras est déjà entraîné
```
Réentraîner : `python train.py` · Test rapide : `python predict.py 0.8 0.6 0.9`. Détails : `mlservice/README.md`.

### 5.4 Frontend

```
cd frontend
npm install
npm start                  → http://localhost:4200
```
Build de production : `npm run build` (sortie dans `frontend/dist/`).

### 5.5 Variables d'environnement (`backend/.env`)

| Variable | Rôle |
|---|---|
| `APP_ENV` | `development` ou `production` |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Connexion MySQL |
| `FRONTEND_URL` | URL d'Angular (liens d'activation) |
| `ALLOWED_ORIGINS`, `ALLOW_LOCALHOST_ANY_PORT` | CORS |
| `SESSION_IDLE_TIMEOUT`, `SESSION_ABSOLUTE_TIMEOUT` | Durées de session |
| `GEMINI_API_KEY` | Clé de l'API Gemini (secrète, serveur uniquement) |
| `GEMINI_MODEL`, `GEMINI_API_URL`, `GEMINI_TIMEOUT`, `GEMINI_TEMPERATURE` | Modèle, URL de l'API, délai (s), température |
| `GEMINI_MAX_ANALYSES_PAR_HEURE` | Quota d'analyses par heure et par utilisateur |
| `MAIL_ENABLED`, `MAIL_HOST`… | Envoi facultatif des liens d'activation par email |

### 5.6 Comptes de démonstration

1. Administrateur : `php bin/creer-admin.php admin`.
2. Encadreur : *Encadreurs → Créer un compte encadreur* ; copiez le lien d'activation affiché et ouvrez-le pour définir le mot de passe.
3. Stagiaire : inscription publique (*Inscription*, avec CV) puis validation dans *Inscriptions*, ou création directe dans *Stagiaires → Ajouter*.
4. *Affectations* : sélectionnez l'encadreur et plusieurs stagiaires ; *Sujets* : attribuez un sujet.
5. Connectez-vous en encadreur pour créer des tâches, planifier une réunion, évaluer ; en stagiaire pour soumettre tâches et livrables.

---

## 6. Tests

```
cd backend
php tests/run.php          # tests unitaires + parcours HTTP (crée une base dédiée gestion_stages_test)
cd ../frontend && npm run build
```

`tests/run.php` part de l'**ancien schéma avec ses données** (`database/legacy/schema.sql`), applique les migrations (deux fois, pour vérifier l'idempotence), démarre un serveur PHP sur cette base de test ainsi qu'un **faux serveur Gemini** (`tests/Support/gemini_mock.php`, même format de requêtes et de réponses que l'API de Google : succès, quota, panne, JSON invalide, réponse bloquée, sujets inventés) puis joue les parcours des trois rôles. Aucune clé réelle n'est nécessaire pour les tests. La base de développement n'est jamais modifiée.

**Résultats obtenus (12/12/2026)** — PHP 8.3, MariaDB 10.11, Node 22 :

| Suite | Résultat |
|---|---|
| Syntaxe PHP (`php -l` sur tout le backend) | aucune erreur |
| Backend : unitaires + intégration HTTP (dont 58 sur Gemini) | **266/266 assertions réussies** |
| Build Angular de production | réussi (bundle initial 957 ko, pages chargées à la demande) |
| Chaîne complète Angular → PHP → Gemini (faux serveur) | analyse, top 5, scores et justifications affichés, sans erreur console |

Couverture des parcours : connexion des 3 rôles, création/activation/désactivation d'encadreurs, affectation multiple et capacité, réaffectation et perte d'accès, sujets proposés/validés/attribués, étapes et pédagogie, tâches (création, soumission, validation, correction, commentaires) et **calcul de progression**, livrables versionnés (validation, refus justifié, faux PDF refusé), évaluations (note calculée, publication, PDF), messagerie (pièces jointes, non lus, interlocuteurs non autorisés), réunions (planification, modification, annulation, compte rendu, notifications), notifications, récupération des mots de passe (stagiaire et encadreur), CSRF, CORS, limitation des tentatives, **IDOR** (fiches, tâches, CV, livrables, évaluations, notifications), compatibilité avec les données existantes, **analyse Gemini** (sujets réellement disponibles uniquement, score explicable, données personnelles absentes des requêtes, clé jamais exposée, cache, historique CNN lisible, erreurs sans résultat fictif), suppression en cascade avec nettoyage des fichiers.

Non testé automatiquement : l'interface Angular n'a pas de tests unitaires (aucun n'existait) ; elle a été vérifiée par compilation et par captures d'écran des trois espaces dans un navigateur headless, sans erreur dans la console. L'envoi d'emails (facultatif) n'a pas été testé. **L'API réelle de Google n'a pas pu être appelée** depuis l'environnement de développement (accès réseau bloqué) : l'intégration a été testée contre le faux serveur reproduisant le format officiel ; faites un premier essai avec votre clé.
