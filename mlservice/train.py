"""
Entraînement du modèle de Deep Learning (MLP) de compatibilité CV / sujet de stage.

    python train.py               # génère dataset.csv s'il n'existe pas, puis entraîne
    python train.py --regenerer   # régénère le dataset synthétique avant l'entraînement

Le modèle reçoit 3 critères normalisés entre 0 et 1 :
    skills_match      taux de compatibilité des compétences
    experience_match  taux de compatibilité des expériences
    education_match   taux de compatibilité de la formation
et prédit compatibility_score (0 à 1), converti ensuite en pourcentage.

Architecture (volontairement minimale, facile à présenter) :
    Entrée (3) → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)

IMPORTANT : le dataset fourni est SYNTHÉTIQUE. Il sert uniquement à démontrer le
fonctionnement du prototype. Des performances réelles exigent un dataset construit à
partir d'évaluations de compatibilité validées par les encadreurs.
"""

import argparse
import csv
import json
import os
from datetime import datetime, timezone

import numpy as np

DOSSIER = os.path.dirname(os.path.abspath(__file__))
CHEMIN_DATASET = os.path.join(DOSSIER, "dataset.csv")
CHEMIN_MODELE = os.path.join(DOSSIER, "model.keras")
CHEMIN_METRIQUES = os.path.join(DOSSIER, "metrics.json")

COLONNES = ["skills_match", "experience_match", "education_match"]
CIBLE = "compatibility_score"
GRAINE = 42
NB_LIGNES = 1000
PART_TEST = 0.2
EPOCHS = 50  # 50 epochs maximum, comme demandé


# ------------------------------------------------------------------
# 1. Dataset synthétique
# ------------------------------------------------------------------
def score_reference(s, e, f):
    """
    Règle métier utilisée pour ÉTIQUETER les exemples synthétiques :
      - les compétences pèsent le plus (55 %), puis l'expérience (25 %) et la formation (20 %) ;
      - un sujet dont moins de 30 % des compétences sont maîtrisées est pénalisé (× 0,6) :
        les compétences sont un prérequis, ce que une simple moyenne ne capture pas ;
      - petit bonus quand compétences ET expérience sont bonnes ensemble (synergie).
    Cette règle non linéaire justifie l'emploi d'un réseau de neurones plutôt
    qu'une moyenne pondérée.
    """
    score = 0.55 * s + 0.25 * e + 0.20 * f
    score = np.where(s < 0.3, score * 0.6, score)
    score = score + 0.05 * s * e
    return score


def generer_dataset(chemin=CHEMIN_DATASET, n=NB_LIGNES):
    """Crée dataset.csv : critères tirés au hasard entre 0 et 1, score = règle + léger bruit."""
    rng = np.random.default_rng(GRAINE)
    s = rng.uniform(0, 1, n)
    # L'expérience et la formation sont un peu corrélées aux compétences (profil cohérent)
    e = np.clip(0.5 * s + 0.5 * rng.uniform(0, 1, n), 0, 1)
    f = np.clip(0.3 * s + 0.7 * rng.uniform(0, 1, n), 0, 1)
    bruit = rng.normal(0, 0.03, n)  # avis d'encadreurs jamais parfaitement identiques
    y = np.clip(score_reference(s, e, f) + bruit, 0, 1)

    with open(chemin, "w", newline="", encoding="utf-8") as fichier:
        ecrivain = csv.writer(fichier)
        ecrivain.writerow(COLONNES + [CIBLE])
        for ligne in zip(s, e, f, y):
            ecrivain.writerow([f"{v:.4f}" for v in ligne])
    print(f"Dataset synthétique créé : {chemin} ({n} lignes)")


def charger_dataset(chemin=CHEMIN_DATASET):
    """Lit le CSV et vérifie que toutes les valeurs sont bien normalisées entre 0 et 1."""
    donnees = np.genfromtxt(chemin, delimiter=",", skip_header=1, dtype=np.float32)
    if donnees.ndim != 2 or donnees.shape[1] != 4:
        raise ValueError("dataset.csv doit contenir exactement 4 colonnes : " + ", ".join(COLONNES + [CIBLE]))
    if np.isnan(donnees).any():
        raise ValueError("dataset.csv contient des valeurs manquantes ou non numériques.")
    if donnees.min() < 0 or donnees.max() > 1:
        raise ValueError("Toutes les valeurs de dataset.csv doivent être normalisées entre 0 et 1.")
    return donnees[:, :3], donnees[:, 3:]


def separer(x, y, part_test=PART_TEST):
    """Séparation entraînement / test (80 % / 20 %) après mélange reproductible."""
    rng = np.random.default_rng(GRAINE)
    indices = rng.permutation(len(x))
    n_test = int(len(x) * part_test)
    test, train = indices[:n_test], indices[n_test:]
    return x[train], x[test], y[train], y[test]


# ------------------------------------------------------------------
# 2. Modèle MLP (TensorFlow / Keras)
# ------------------------------------------------------------------
def construire_modele():
    import tensorflow as tf
    from tensorflow import keras

    tf.keras.utils.set_random_seed(GRAINE)
    modele = keras.Sequential(
        [
            keras.Input(shape=(3,), name="criteres"),
            keras.layers.Dense(8, activation="relu", name="cachee_1"),
            keras.layers.Dense(2, activation="relu", name="cachee_2"),
            keras.layers.Dense(1, activation="sigmoid", name="score"),
        ],
        name="mlp_compatibilite",
    )
    modele.compile(optimizer=keras.optimizers.Adam(learning_rate=0.01), loss="mse", metrics=["mae"])
    return modele


def entrainer(regenerer=False):
    if regenerer or not os.path.exists(CHEMIN_DATASET):
        generer_dataset()

    x, y = charger_dataset()
    x_train, x_test, y_train, y_test = separer(x, y)
    print(f"Entraînement : {len(x_train)} exemples · Test : {len(x_test)} exemples")

    modele = construire_modele()
    modele.summary()
    historique = modele.fit(
        x_train, y_train,
        epochs=EPOCHS, batch_size=32, validation_split=0.1, verbose=2,
    )

    # Évaluation sur des données jamais vues pendant l'entraînement
    mse_test, mae_test = modele.evaluate(x_test, y_test, verbose=0)
    predictions = modele.predict(x_test, verbose=0)
    # Point de comparaison : une simple moyenne pondérée des 3 critères
    reference = (0.55 * x_test[:, 0] + 0.25 * x_test[:, 1] + 0.20 * x_test[:, 2]).reshape(-1, 1)
    mae_moyenne = float(np.mean(np.abs(reference - y_test)))
    r2 = 1 - float(np.sum((y_test - predictions) ** 2) / np.sum((y_test - y_test.mean()) ** 2))

    modele.save(CHEMIN_MODELE)

    metriques = {
        "date_entrainement": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "architecture": "3 → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)",
        "parametres_entrainables": int(modele.count_params()),
        "optimiseur": "Adam (learning_rate=0.01)",
        "perte": "MSE",
        "metrique": "MAE",
        "epochs": EPOCHS,
        "dataset": {"fichier": "dataset.csv", "lignes": int(len(x)), "entrainement": int(len(x_train)), "test": int(len(x_test)), "synthetique": True},
        "test": {
            "mse": round(float(mse_test), 5),
            "mae": round(float(mae_test), 5),
            "mae_points_pourcentage": round(float(mae_test) * 100, 2),
            "r2": round(r2, 4),
            "mae_moyenne_ponderee": round(mae_moyenne, 5),
        },
        "derniere_epoch": {k: round(float(v[-1]), 5) for k, v in historique.history.items()},
        "avertissement": "Données synthétiques : résultats de démonstration uniquement. "
                         "Les performances réelles exigent des évaluations validées par les encadreurs.",
    }
    with open(CHEMIN_METRIQUES, "w", encoding="utf-8") as fichier:
        json.dump(metriques, fichier, ensure_ascii=False, indent=2)

    print("\n===== Résultats sur le jeu de test =====")
    print(f"MSE : {mse_test:.5f}")
    print(f"MAE : {mae_test:.5f}  (≈ {mae_test * 100:.2f} points de pourcentage)")
    print(f"R²  : {r2:.4f}")
    print(f"MAE d'une moyenne pondérée simple : {mae_moyenne:.5f}")
    print(f"Modèle sauvegardé : {CHEMIN_MODELE}")
    print(f"Métriques : {CHEMIN_METRIQUES}")
    return metriques


if __name__ == "__main__":
    parseur = argparse.ArgumentParser(description="Entraîne le MLP de compatibilité CV / sujet.")
    parseur.add_argument("--regenerer", action="store_true", help="régénère dataset.csv avant l'entraînement")
    entrainer(regenerer=parseur.parse_args().regenerer)
