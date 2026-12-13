# Remplacement du CNN par l'API Google Gemini (12/12/2026)

Objectif : l'analyse des CV et la recommandation des sujets passent par l'API Gemini, appelée par le backend PHP. Architecture, dashboards, authentification et données inchangés ; aucune donnée supprimée (les anciennes analyses CNN restent consultables).

**Créés**
- `backend/app/Services/GeminiService.php` : client unique de l'API (clé en en-tête, JSON imposé par schéma, gestion des erreurs, quotas, délais, nouvelle tentative).
- `backend/app/Services/GeminiException.php`
- `backend/config/gemini.php`
- `backend/tests/Support/gemini_mock.php` : faux serveur Gemini pour les tests.

**Modifiés**
- `backend/app/Services/RecommandationService.php` : analyse en 2 appels Gemini, validation des réponses, score explicable, sujets MySQL uniquement, historique CNN conservé (corrige aussi un `catch (Throwable)` sans import).
- `backend/app/Services/CvTextExtractor.php` : ajout de `anonymiser()` (données personnelles masquées avant l'envoi).
- `backend/app/Controllers/RecommandationController.php` : erreurs Gemini, quota `GEMINI_MAX_ANALYSES_PAR_HEURE`, configuration sans exposer la clé.
- `backend/.env`, `backend/.env.example` : variables `CNN_*` remplacées par `GEMINI_*` (clé vide à renseigner).
- `backend/tests/run.php`, `backend/tests/Feature/ParcoursTests.php`, `backend/tests/Unit/UnitTests.php` : tests Gemini.
- `.gitignore` : tout fichier `.env` ignoré.
- Angular (textes et logique, design inchangé) : `recommandations/recommandations.component.{ts,html}`, `models/recommandation.model.ts`, `models/suivi.model.ts`, `assistant-ia/assistant-ia.component.html`, `tableau-de-bord/tableau-de-bord.component.{ts,html}`, `encadreur/fiche-stagiaire.component.ts`, `accueil/accueil.component.{ts,html}`, `login/login.component.html`, `encadreurs/encadreurs.component.html`, `app.routes.ts`, `services/data.service.ts`, `dashboard/dashboard.component.ts`.
- `README.md`, `backend/README.md`.

**Supprimés (devenus inutiles, après validation de Gemini par les tests)**
- `backend-python/` (service Flask, modèle CNN, dépendances TensorFlow, tests pytest, `.env` contenant le jeton CNN).
- `backend/app/Services/CnnService.php`, `backend/app/Services/CnnException.php`, `backend/config/cnn.php`.

---

# Liste des changements (refonte MVC + rôle encadreur)

Fichiers déplacés des CV existants : `backend/uploads/*.pdf` → `backend/storage/uploads/` (l'ancien dossier reste lu en repli).

`backend/config.local.php` → remplacé par `backend/.env` (mêmes valeurs, jeton CNN conservé).


## Créés (126)

- `backend/.env.example`
- `backend/README.md`
- `backend/app/Controllers/AdminController.php`
- `backend/app/Controllers/AffectationController.php`
- `backend/app/Controllers/AuthController.php`
- `backend/app/Controllers/CompteController.php`
- `backend/app/Controllers/DashboardController.php`
- `backend/app/Controllers/EncadreurController.php`
- `backend/app/Controllers/EvaluationController.php`
- `backend/app/Controllers/FichierController.php`
- `backend/app/Controllers/FiliereController.php`
- `backend/app/Controllers/LivrableController.php`
- `backend/app/Controllers/MessageController.php`
- `backend/app/Controllers/NotificationController.php`
- `backend/app/Controllers/RecommandationController.php`
- `backend/app/Controllers/ReunionController.php`
- `backend/app/Controllers/StagiaireController.php`
- `backend/app/Controllers/SujetController.php`
- `backend/app/Controllers/TacheController.php`
- `backend/app/Core/App.php`
- `backend/app/Core/Config.php`
- `backend/app/Core/Controller.php`
- `backend/app/Core/Database.php`
- `backend/app/Core/Env.php`
- `backend/app/Core/HttpException.php`
- `backend/app/Core/Logger.php`
- `backend/app/Core/Model.php`
- `backend/app/Core/Request.php`
- `backend/app/Core/Response.php`
- `backend/app/Core/Router.php`
- `backend/app/Core/Session.php`
- `backend/app/Middlewares/AuthMiddleware.php`
- `backend/app/Middlewares/CsrfMiddleware.php`
- `backend/app/Middlewares/Middleware.php`
- `backend/app/Middlewares/RateLimitMiddleware.php`
- `backend/app/Middlewares/RoleMiddleware.php`
- `backend/app/Middlewares/StagiaireAccessMiddleware.php`
- `backend/app/Models/Admin.php`
- `backend/app/Models/Affectation.php`
- `backend/app/Models/Encadreur.php`
- `backend/app/Models/Evaluation.php`
- `backend/app/Models/Filiere.php`
- `backend/app/Models/HistoriqueActivite.php`
- `backend/app/Models/Livrable.php`
- `backend/app/Models/Message.php`
- `backend/app/Models/Notification.php`
- `backend/app/Models/Reunion.php`
- `backend/app/Models/Stagiaire.php`
- `backend/app/Models/Sujet.php`
- `backend/app/Models/SujetEtape.php`
- `backend/app/Models/Tache.php`
- `backend/app/Models/TacheCommentaire.php`
- `backend/app/Models/Utilisateur.php`
- `backend/app/Services/AccessControl.php`
- `backend/app/Services/AnalyseException.php`
- `backend/app/Services/AuthService.php`
- `backend/app/Services/CnnException.php`
- `backend/app/Services/CvIllisibleException.php`
- `backend/app/Services/EvaluationService.php`
- `backend/app/Services/FileService.php`
- `backend/app/Services/Journal.php`
- `backend/app/Services/MailService.php`
- `backend/app/Services/NotificationService.php`
- `backend/app/Services/PasswordService.php`
- `backend/app/Services/ProgressionService.php`
- `backend/app/Services/QuestionSecuriteService.php`
- `backend/app/Services/RateLimiter.php`
- `backend/app/Services/TokenService.php`
- `backend/app/Support/PdfDocument.php`
- `backend/app/Support/SqlSplitter.php`
- `backend/app/Validators/Validator.php`
- `backend/bin/.htaccess`
- `backend/bin/bootstrap.php`
- `backend/bin/creer-admin.php`
- `backend/bin/hacher-mots-de-passe.php`
- `backend/bin/migrate.php`
- `backend/config/.htaccess`
- `backend/config/app.php`
- `backend/config/cnn.php`
- `backend/config/cors.php`
- `backend/config/database.php`
- `backend/config/mail.php`
- `backend/config/session.php`
- `backend/database/.htaccess`
- `backend/database/migrations/2026_12_12_000001_schema_initial.sql`
- `backend/database/migrations/2026_12_12_000002_comptes_encadreurs_affectations.sql`
- `backend/database/migrations/2026_12_12_000003_suivi_des_stages.sql`
- `backend/database/migrations/2026_12_12_000004_communication_journal.sql`
- `backend/public/.htaccess`
- `backend/public/index.php`
- `backend/routes/.htaccess`
- `backend/routes/api.php`
- `backend/storage/.htaccess`
- `backend/storage/uploads/.gitkeep`
- `backend/tests/.htaccess`
- `backend/tests/Feature/ParcoursTests.php`
- `backend/tests/HttpClient.php`
- `backend/tests/TestCase.php`
- `backend/tests/Unit/UnitTests.php`
- `backend/tests/run.php`
- `frontend/src/app/activer-compte/activer-compte.component.ts`
- `frontend/src/app/admin/admin-pages.component.ts`
- `frontend/src/app/encadreur/encadreur-dashboard.component.ts`
- `frontend/src/app/encadreur/encadreur-pages.component.ts`
- `frontend/src/app/encadreur/fiche-stagiaire.component.ts`
- `frontend/src/app/encadreur/mes-stagiaires.component.ts`
- `frontend/src/app/messagerie/messagerie.component.ts`
- `frontend/src/app/models/suivi.model.ts`
- `frontend/src/app/services/api.service.ts`
- `frontend/src/app/services/suivi.service.ts`
- `frontend/src/app/shared/activites.component.ts`
- `frontend/src/app/shared/calendrier.component.ts`
- `frontend/src/app/shared/evaluations.component.ts`
- `frontend/src/app/shared/kanban.component.ts`
- `frontend/src/app/shared/libelles.ts`
- `frontend/src/app/shared/livrables.component.ts`
- `frontend/src/app/shared/modal.component.ts`
- `frontend/src/app/shared/notifications-etat.service.ts`
- `frontend/src/app/shared/notifications-menu.component.ts`
- `frontend/src/app/shared/progress-ring.component.ts`
- `frontend/src/app/shared/reunions.component.ts`
- `frontend/src/app/shared/tache-detail.component.ts`
- `frontend/src/app/shared/tache-form.component.ts`
- `frontend/src/app/shared/taches-board.component.ts`
- `frontend/src/app/shared/timeline-taches.component.ts`
- `frontend/src/app/stagiaire/stagiaire-pages.component.ts`

## Modifiés (40)

- `README.md`
- `backend-python/.env.example`
- `backend-python/README.md`
- `backend-python/app.py`
- `backend-python/config.py`
- `backend-python/preprocessing/dataset.py`
- `backend-python/train.py`
- `backend/.gitignore`
- `backend/.htaccess`
- `backend/composer.json`
- `frontend/src/app/app.component.html`
- `frontend/src/app/app.component.ts`
- `frontend/src/app/app.routes.ts`
- `frontend/src/app/dashboard/dashboard.component.html`
- `frontend/src/app/dashboard/dashboard.component.ts`
- `frontend/src/app/encadreurs/encadreur-form.component.html`
- `frontend/src/app/encadreurs/encadreur-form.component.ts`
- `frontend/src/app/encadreurs/encadreurs.component.html`
- `frontend/src/app/encadreurs/encadreurs.component.ts`
- `frontend/src/app/guards/auth.guard.ts`
- `frontend/src/app/login/login.component.html`
- `frontend/src/app/login/login.component.ts`
- `frontend/src/app/models/encadreur.model.ts`
- `frontend/src/app/models/stagiaire.model.ts`
- `frontend/src/app/models/sujet.model.ts`
- `frontend/src/app/mon-compte/mon-compte.component.html`
- `frontend/src/app/mon-compte/mon-compte.component.ts`
- `frontend/src/app/services/api.config.ts`
- `frontend/src/app/services/auth.interceptor.ts`
- `frontend/src/app/services/auth.service.ts`
- `frontend/src/app/services/data.service.ts`
- `frontend/src/app/stagiaires/stagiaire-encadreurs.component.html`
- `frontend/src/app/stagiaires/stagiaire-encadreurs.component.ts`
- `frontend/src/app/sujets/sujet-form.component.html`
- `frontend/src/app/sujets/sujet-form.component.ts`
- `frontend/src/app/sujets/sujets.component.html`
- `frontend/src/app/sujets/sujets.component.ts`
- `frontend/src/app/tableau-de-bord/tableau-de-bord.component.html`
- `frontend/src/app/tableau-de-bord/tableau-de-bord.component.ts`
- `frontend/src/styles.css`

## Déplacés / renommés (9)

- `backend/lib/.htaccess` → `backend/app/.htaccess`
- `backend/lib/CnnService.php` → `backend/app/Services/CnnService.php`
- `backend/lib/CvTextExtractor.php` → `backend/app/Services/CvTextExtractor.php`
- `backend/lib/RecommandationService.php` → `backend/app/Services/RecommandationService.php`
- `backend/migration_livrables.sql` → `backend/database/legacy/migration_livrables.sql`
- `backend/migration_securite_ia.sql` → `backend/database/legacy/migration_securite_ia.sql`
- `backend/schema.sql` → `backend/database/legacy/schema.sql`
- `backend/uploads/.gitkeep` → `backend/storage/logs/.gitkeep`
- `backend/uploads/.htaccess` → `backend/storage/uploads/.htaccess`

## Supprimés (logique refactorisée dans app/) (21)

- `backend/analyses.php`
- `backend/auth.php`
- `backend/compte.php`
- `backend/config.local.example.php`
- `backend/config.php`
- `backend/creer_admin.php`
- `backend/encadreurs.php`
- `backend/fichier.php`
- `backend/filieres.php`
- `backend/lib/fichiers.php`
- `backend/lib/questions_securite.php`
- `backend/lib/securite.php`
- `backend/migrate_passwords.php`
- `backend/recommandation.php`
- `backend/recuperation.php`
- `backend/reset_password.php`
- `backend/session.php`
- `backend/stagiaires.php`
- `backend/sujets.php`
- `backend/upload_cv.php`
- `backend/upload_livrable.php`

## Corrections du 13/12/2026

- **Bug Gemini principal** : `config/gemini.php` lisait une variable d'environnement portant le nom de la clé elle-même (`Env::get('AQ.…')`) au lieu de `GEMINI_API_KEY` ; la clé était donc toujours vide (« Gemini n'est pas configuré », erreur 503) et la clé était exposée dans le code. Corrigé.
- **Gemini plus robuste** (`GeminiService`) : modèle de secours automatique en cas de quota (429), surcharge (503), délai ou modèle introuvable (`GEMINI_FALLBACK_MODELS`) ; réflexion réduite (`GEMINI_THINKING_LEVEL=low`) pour des réponses plus rapides, retirée automatiquement si un modèle la refuse ; délai porté à 90 s ; certificats SSL fournis (`config/cacert.pem`) pour l'erreur cURL 60 sous XAMPP/Windows ; messages clairs pour clé invalide/expirée, clé `AQ.` refusée, DNS, SSL.
- **Nouveau script** `bin/tester-gemini.php` : diagnostic de la clé et du modèle en une commande.
- `.env` : `MAIL_ENCRYPTION=SS` (valeur invalide) remplacé par une valeur vide ; ajout des variables `ML_SERVICE_*` et des nouvelles variables Gemini (aussi dans `.env.example`).
- Tests : ils écrivaient dans le vrai journal `storage/logs/app.log` ; ils utilisent maintenant un dossier temporaire (`LOGS_DIR`). Résultat : 292/292 assertions réussies.
- Guide de lancement : `LANCEMENT.md`.

### Analyse plus rapide
- Les étapes simples (exigences des sujets, explications) utilisent un modèle rapide (`GEMINI_MODEL_RAPIDE=gemini-3.5-flash-lite`, réflexion `minimal`), avec le modèle principal en secours.
- Les explications sont facultatives : délai maximal de 30 s (`GEMINI_TIMEOUT_EXPLICATIONS`) sans nouvelle tentative ; au-delà, un résumé factuel des critères est affiché.
- Consigne du profil plus concise (preuves de 10 mots maximum, 25 compétences au maximum) : moins de texte à générer.
- La durée de chaque appel à Gemini est écrite dans `storage/logs/app.log` (`[gemini] … en X s`).
