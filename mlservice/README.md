# mlservice — Microservice de Deep Learning (TensorFlow / Keras)

Petit service Python **indépendant**, dédié uniquement au score de compatibilité
entre le profil d'un étudiant et un sujet de stage. Il est appelé par le backend PHP,
jamais par le navigateur.

| Fichier | Rôle |
|---|---|
| `train.py` | crée `dataset.csv` (synthétique) si besoin, entraîne le MLP, l'évalue, sauvegarde `model.keras` et `metrics.json` |
| `predict.py` | charge le modèle, valide les critères, prédit les scores (aussi utilisable en ligne de commande) |
| `app.py` | API REST Flask (`/health`, `/predict`). Le modèle est chargé **une seule fois** au démarrage |
| `dataset.csv` | 1 000 exemples synthétiques : `skills_match, experience_match, education_match, compatibility_score` |
| `model.keras` | modèle entraîné (53 paramètres) |
| `metrics.json` | résultats réels de l'entraînement et du test |
| `requirements.txt` | dépendances : tensorflow, flask, numpy |

## Le réseau de neurones (MLP)

```
 compétences ─┐
 expériences ─┼─► Dense(8, ReLU) ─► Dense(2, ReLU) ─► Dense(1, Sigmoid) ─► score (0 à 1) × 100 = %
 formation  ──┘
```

- **Entrées** (3 valeurs entre 0 et 1) : taux de compatibilité des compétences, des expériences et de la formation.
- **Couche cachée 1** : 8 neurones ReLU, qui combinent les 3 critères.
- **Couche cachée 2** : 2 neurones ReLU (goulot d'étranglement : le réseau résume l'information).
- **Sortie** : 1 neurone Sigmoid, donc un score toujours compris entre 0 et 1.
- Entraînement avec `Sequential`, l'optimiseur **Adam**, la perte **MSE** et la métrique **MAE**, sur **50 epochs**.

Pourquoi un réseau plutôt qu'une moyenne ? Les données d'apprentissage contiennent une règle non linéaire
(un sujet dont moins de 30 % des compétences sont maîtrisées est fortement pénalisé). Une moyenne pondérée
ne peut pas la reproduire, alors que le MLP l'apprend : sur le jeu de test, il fait **0,038** d'erreur absolue
moyenne contre **0,047** pour une moyenne pondérée.

## Le dataset (synthétique)

`train.py` génère 1 000 lignes : des critères tirés au hasard entre 0 et 1 (l'expérience et la formation
sont légèrement corrélées aux compétences), étiquetées par une règle métier explicite, plus un léger bruit :

```
score = 0,55 × compétences + 0,25 × expérience + 0,20 × formation
si compétences < 0,3 : score × 0,6
score + 0,05 × compétences × expérience   (+ bruit gaussien σ = 0,03, borné entre 0 et 1)
```

> ⚠️ **Ces données sont synthétiques.** Elles servent uniquement à démontrer le prototype.
> Pour mesurer des performances réelles, il faut un dataset construit à partir d'évaluations de
> compatibilité **validées par les encadreurs** (par exemple, la note qu'un encadreur donne à
> l'adéquation entre un stagiaire et son sujet). Il suffit alors de remplacer `dataset.csv`
> (mêmes colonnes) et de relancer `python train.py`.

Séparation : 80 % entraînement (dont 10 % de validation pendant l'entraînement) et 20 % test, avec un mélange reproductible (graine 42).

## Résultats réels de l'entraînement (13/12/2026)

| Mesure (jeu de test, 200 exemples) | Valeur |
|---|---|
| MSE | 0,00232 |
| MAE | 0,0379 (≈ 3,8 points de pourcentage) |
| R² | 0,9675 |
| MAE d'une moyenne pondérée simple (comparaison) | 0,0466 |

Exemples de prédictions : `python predict.py 0.8 0.6 0.9` → **81,2 %** · `python predict.py 0.2 0.9 0.9` → **43,7 %**.
Pour ce second cas (20 % des compétences seulement), une moyenne pondérée simple donnerait 51,5 % et la règle
d'étiquetage environ 32 % : le réseau a appris la pénalité, mais seulement en partie (43,7 %), ce qui est
normal pour un modèle de 53 paramètres entraîné 50 epochs sur peu d'exemples situés près de ce seuil.

## Installation et lancement

Python 3.10 à 3.12 recommandé (sous Windows : Python 3.11 64 bits).

```bash
cd mlservice
python -m venv .venv
# Windows : .venv\Scripts\activate     ·     Linux / macOS : source .venv/bin/activate
pip install -r requirements.txt

python train.py          # facultatif : model.keras est déjà fourni (≈ 15 s sur un processeur)
python app.py            # service prêt sur http://127.0.0.1:5000
```

Vérification :

```bash
curl http://127.0.0.1:5000/health
curl -X POST http://127.0.0.1:5000/predict -H "Content-Type: application/json" \
     -d "{\"criteres\": [{\"skills_match\": 0.8, \"experience_match\": 0.6, \"education_match\": 0.9}]}"
# → {"scores": [0.8123], "modele": {...}}
```

Variables facultatives : `ML_SERVICE_HOST` (127.0.0.1), `ML_SERVICE_PORT` (5000),
`ML_SERVICE_TOKEN` (si défini, le backend doit envoyer la même valeur, voir `backend/.env`).

## Contrat de l'API

`POST /predict`

```json
{ "criteres": [ { "skills_match": 0.85, "experience_match": 0.58, "education_match": 1.0 } ] }
```

- 1 à 100 lignes, chacune avec **exactement** les 3 critères, nombres entre 0 et 1, sinon **HTTP 422** avec un message clair.
- Réponse : `{"scores": [0.8279], "modele": {...}}`, avec les scores dans le même ordre que les lignes.
- Le service ne reçoit **aucune donnée personnelle** : ni CV, ni nom, ni titre de sujet. Il ne reçoit que des nombres.
