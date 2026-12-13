# Couche IA hybride : Gemini + Deep Learning (TensorFlow / Keras)

Seule la couche d'intelligence artificielle a été modifiée. Le design, les dashboards, l'authentification,
les rôles, les permissions, la base de données (aucune table ni colonne ajoutée) et l'architecture PHP MVC
sont inchangés. Les routes API restent les mêmes et leurs réponses gardent le même format.

## 1. Qui fait quoi ?

| Étape | Qui | Détail |
|---|---|---|
| 1. Dépôt du CV | Angular → PHP | inchangé |
| 2. Lecture du CV | **Gemini** | texte extrait sur le serveur et **anonymisé** (nom, email, téléphone, adresse…), puis Gemini renvoie un profil **JSON** : compétences (avec niveau et preuve), expériences, formations, langues. Ce profil est mis en cache. |
| 3. Sujets disponibles | PHP / MySQL | sujets approuvés et libres de la filière (inchangé) |
| 4. Compréhension des sujets | **Gemini** | pour chaque sujet : compétences exigées, expériences attendues, formations attendues (JSON). Les compétences saisies dans l'application font foi. Le résultat est mis en cache par sujet. |
| 5. Critères | **PHP** (`CompatibiliteService`) | 3 taux entre 0 et 1 : compétences, expériences, formation (formules ci-dessous) |
| 6. Score | **MLP TensorFlow / Keras** (`mlservice`) | le backend envoie les 3 critères et le modèle prédit un score entre 0 et 1, converti en % |
| 7. Classement | PHP | tri par score décroissant, 5 meilleurs sujets |
| 8. Explication | **Gemini** | justification de chaque recommandation et synthèse, **sans modifier les scores** (contrôlé par le serveur) |
| 9. Affichage | Angular | interfaces existantes |

**Gemini ne produit jamais le score.** Les recommandations restent une **aide à la décision** :
l'attribution d'un sujet est toujours faite par l'administrateur (bouton « Attribuer » existant).

## 2. Les 3 critères (calculés en PHP, déterministes)

- **skills_match** : pour chaque compétence exigée par le sujet, on compte 0 si elle est absente du profil, sinon `0,5 + 0,5 × niveau / 100`. On fait ensuite la moyenne sur les compétences exigées.
- **experience_match** : `0,8 × part des compétences et expériences attendues retrouvées dans les expériences et projets du CV + 0,2 × min(1, nombre d'expériences / 2)`.
- **education_match** : `0,6 × part des domaines de formation attendus retrouvés (diplômes, domaine, filière) + 0,4 × filière`. La filière vaut 1 si le sujet est réservé à la filière de l'étudiant, et 0,5 s'il est ouvert à toutes. Si le sujet ne précise aucun domaine, seule la filière compte.

## 3. Le réseau de neurones

`3 entrées → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)`. Il a été construit avec `Sequential`, l'optimiseur Adam,
la perte MSE et la métrique MAE, et entraîné sur 50 epochs. Il compte 53 paramètres. Tout est expliqué dans `mlservice/README.md`.

## 4. Communication PHP ↔ Python

```
RecommandationService (PHP)
   │  MlService::etat()       GET  http://127.0.0.1:5000/health    ← vérifié AVANT d'appeler Gemini (pas de quota gaspillé)
   │  MlService::predire()    POST http://127.0.0.1:5000/predict
   │       {"criteres": [{"skills_match": 0.85, "experience_match": 0.58, "education_match": 1.0}, …]}
   ▼                          ← {"scores": [0.8279, …]}
mlservice/app.py (Flask) ── modèle model.keras chargé une seule fois au démarrage
```

- Seuls des nombres sont transmis : aucun CV, aucun nom, aucun titre de sujet.
- Le service écoute sur `127.0.0.1`. Un jeton partagé est possible : la variable `ML_SERVICE_TOKEN` envoie l'en-tête `X-ML-Token`.
- Les réponses sont contrôlées : nombre de scores et bornes [0, 1].

## 5. Gestion des erreurs : rien n'est inventé

| Situation | Comportement |
|---|---|
| Clé Gemini absente | HTTP 503, message clair (inchangé) |
| Service Python arrêté | HTTP 503 « Le service de Deep Learning (mlservice) est injoignable… », **avant** tout appel à Gemini |
| Réponse du service incohérente | HTTP 502, rien n'est enregistré |
| Gemini indisponible pour le profil ou les sujets | HTTP 429/503/502/422 selon le cas, rien n'est enregistré (inchangé) |
| Gemini indisponible pour les **explications** seulement | les scores du modèle sont conservés, chaque sujet reçoit un **résumé factuel** de ses critères et un message prévient l'utilisateur |
| Données invalides pour le modèle | refusées par PHP avant l'envoi, puis par le service Python (HTTP 422) |

La clé Gemini reste dans `backend/.env` et n'est jamais envoyée au navigateur.

## 6. Installation et lancement

1. Backend PHP (XAMPP) : comme avant. Ajoutez si besoin dans `backend/.env` (les valeurs par défaut conviennent en local) :
   ```
   ML_SERVICE_URL=http://127.0.0.1:5000
   ML_SERVICE_TOKEN=
   ML_SERVICE_TIMEOUT=15
   ```
2. Microservice : voir `mlservice/README.md`.
   ```bash
   cd mlservice
   pip install -r requirements.txt
   python app.py
   ```
3. Frontend : `cd frontend && npm start` (inchangé).

## 7. Fichiers ajoutés et modifiés

**Ajoutés**
- `mlservice/` : `app.py`, `train.py`, `predict.py`, `dataset.csv`, `model.keras`, `metrics.json`, `requirements.txt`, `README.md`
- `backend/app/Services/CompatibiliteService.php` : calcul des 3 critères
- `backend/app/Services/MlService.php`, `backend/app/Services/MlException.php` : client du microservice
- `backend/config/ml.php` : configuration du microservice
- `backend/tests/Support/ml_mock.php` : faux microservice pour les tests PHP

**Modifiés**
- `backend/app/Services/RecommandationService.php` : étape de recommandation remplacée par la chaîne hybride. L'étape 1 (profil du CV par Gemini) est inchangée.
- `backend/app/Controllers/RecommandationController.php` : gestion de `MlException`, état du microservice dans `GET /analyses`
- `backend/config/app.php` : `cache_dir` (cache des exigences des sujets)
- `backend/.env.example` : variables `ML_SERVICE_*`
- `backend/tests/` : faux Gemini adapté aux nouvelles étapes, nouveaux tests unitaires et fonctionnels
- `frontend/` (adaptation minimale) : affichage du détail du score (« Réseau de neurones (compétences 85, expérience 58, formation 100) → 83 % »), libellés des étapes de chargement, badge « Gemini + Deep Learning », types TypeScript
- `.gitignore` : cache de l'IA et fichiers Python

Les analyses déjà enregistrées (Gemini seul, CNN, ancien moteur) restent consultables telles quelles.

## 8. Résultats réels des tests

- **Entraînement** (TensorFlow 2.22, processeur, environ 11 s) : MAE de test **0,0379**, R² **0,9675** et MSE 0,00232, contre une MAE de 0,0466 pour une moyenne pondérée.
- **Tests backend** `php backend/tests/run.php` : **292 / 292 assertions réussies**. Ils couvrent les critères, la validation, les explications sans effet sur les scores, les pannes du service ML et de Gemini, l'absence de données personnelles envoyées au service Python et le cache.
- **Test de bout en bout** avec le **vrai microservice TensorFlow** (Gemini remplacé par le serveur de test local, car aucune clé ni accès Internet à Google n'étaient disponibles dans l'environnement de test). L'analyse a été lancée sur un CV « Angular, TypeScript, PHP, MySQL, Git, Python » :

| Rang | Sujet | Critères C / E / F | Sortie du MLP | Score |
|---|---|---|---|---|
| 1 | Tableau de bord Angular temps réel | 85 / 58 / 100 | 0,8279 | 83 % |
| 2 | API REST de gestion documentaire | 64 / 37 / 100 | 0,6222 | 62 % |
| 3 | Chatbot d'orientation des étudiants | 28 / 30 / 80 | 0,3159 | 32 % |
| 4 | Prévision de la demande par apprentissage automatique | 0 / 50 / 80 | 0,1802 | 18 % |

  Quand le service Python est arrêté, l'analyse renvoie HTTP 503 avec le message clair et rien n'est enregistré.
- **À faire de votre côté** : un essai avec votre vraie clé Gemini (`GEMINI_API_KEY` dans `backend/.env`). C'est la seule étape qui n'a pas pu être exécutée ici.
