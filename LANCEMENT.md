# Lancer le projet (Windows + XAMPP)

Le projet tourne avec **3 parties** : le backend PHP (Apache de XAMPP), le frontend Angular et le microservice Python (score du réseau de neurones). MySQL doit être démarré dans XAMPP.

## 0. Prérequis (une seule fois)

| Outil | Version | Vérification |
|---|---|---|
| XAMPP | PHP 8.1 ou plus | `php -v` |
| Node.js | 18 ou 20 (LTS) | `node -v` |
| Python | 3.10 à 3.12 (3.11 conseillé) | `python --version` |

Dans `C:\xampp\php\php.ini`, vérifiez que ces lignes **n'ont pas** de `;` devant, puis redémarrez Apache :

```
extension=curl
extension=fileinfo
extension=mbstring
extension=pdo_mysql
extension=zip
```

## 1. Placer le projet

Copiez le dossier `stage` dans `C:\xampp\htdocs\` pour obtenir `C:\xampp\htdocs\stage\backend` et `C:\xampp\htdocs\stage\frontend`.
(Angular appelle l'API sur `http://localhost/stage/backend/api` : le dossier doit s'appeler **stage**.)

Dans le panneau XAMPP, démarrez **Apache** et **MySQL**.

## 2. Backend PHP (base de données + clé Gemini)

Ouvrez un terminal dans `C:\xampp\htdocs\stage\backend` :

```bat
C:\xampp\php\php.exe bin\migrate.php
C:\xampp\php\php.exe bin\creer-admin.php admin
```

- `migrate.php` crée la base `gestion_stagiaires` et les tables (sans rien effacer si elle existe déjà).
- `creer-admin.php` crée le compte administrateur (le mot de passe est demandé au clavier).

Vérifiez la clé Gemini dans `backend\.env` (`GEMINI_API_KEY=...`), puis testez-la :

```bat
C:\xampp\php\php.exe bin\tester-gemini.php
```

Vous devez voir `✔ Gemini fonctionne`. Sinon, le message indique la cause (clé, quota, SSL, réseau).

## 3. Microservice Python (réseau de neurones)

Terminal dans `C:\xampp\htdocs\stage\mlservice` :

```bat
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
python app.py
```

Laissez cette fenêtre ouverte (le service écoute sur `http://127.0.0.1:5000`). Les fois suivantes : `venv\Scripts\activate` puis `python app.py`.
Le modèle `model.keras` est déjà entraîné ; `python train.py` ne sert qu'à le réentraîner.

## 4. Frontend Angular

Nouveau terminal dans `C:\xampp\htdocs\stage\frontend` :

```bat
npm install
npm start
```

Ouvrez **http://localhost:4200** et connectez-vous avec le compte administrateur.

## Ordre de démarrage au quotidien

1. XAMPP : Apache + MySQL
2. `mlservice` : `venv\Scripts\activate` puis `python app.py`
3. `frontend` : `npm start`

## Problèmes fréquents

| Message | Solution |
|---|---|
| « L'analyse par Gemini n'est pas configurée » | `GEMINI_API_KEY` vide dans `backend\.env` |
| « Quota de l'API Gemini atteint » | Quota gratuit épuisé : attendez (quota par minute/jour) ; le modèle de secours `GEMINI_FALLBACK_MODELS` est essayé automatiquement |
| « Connexion HTTPS à Gemini impossible (certificats SSL) » | Le fichier `backend\config\cacert.pem` doit être présent (fourni) |
| « Gemini n'a pas répondu à temps » ou analyse lente | Réessayez ; regardez les durées `[gemini] … en X s` dans `backend/storage/logs/app.log`. Une 2e analyse du même CV est quasi instantanée (cache) |
| « Le service de Deep Learning (mlservice) est injoignable » | Lancez `python app.py` dans `mlservice` |
| Page blanche / erreur CORS | Le projet doit être dans `htdocs\stage`, Apache démarré |
| `php` n'est pas reconnu | Utilisez `C:\xampp\php\php.exe` ou ajoutez `C:\xampp\php` au PATH |
