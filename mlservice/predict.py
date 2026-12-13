"""
Prédiction du score de compatibilité avec le modèle entraîné (model.keras).

Utilisé par app.py (chargé UNE SEULE FOIS au démarrage du microservice)
et utilisable en ligne de commande pour une démonstration :

    python predict.py 0.8 0.6 0.9
    → Score de compatibilité : 76.4 %
"""

import os
import sys

import numpy as np

DOSSIER = os.path.dirname(os.path.abspath(__file__))
CHEMIN_MODELE = os.path.join(DOSSIER, "model.keras")
CRITERES = ("skills_match", "experience_match", "education_match")
MAX_LIGNES = 100


class DonneesInvalides(ValueError):
    """Critères reçus incorrects (type, nombre ou valeur hors de [0, 1])."""


def charger_modele(chemin=CHEMIN_MODELE):
    """Charge le modèle Keras entraîné. Aucun réentraînement ici."""
    if not os.path.exists(chemin):
        raise FileNotFoundError(f"Modèle introuvable : {chemin}. Lancez d'abord « python train.py ».")
    from tensorflow import keras

    return keras.models.load_model(chemin)


def valider(lignes):
    """
    Vérifie les critères envoyés par le backend PHP :
    une liste (1 à 100 éléments) d'objets contenant exactement les 3 critères,
    chacun étant un nombre entre 0 et 1. Retourne un tableau numpy (n, 3).
    """
    if not isinstance(lignes, list) or not 1 <= len(lignes) <= MAX_LIGNES:
        raise DonneesInvalides(f"« criteres » doit être une liste de 1 à {MAX_LIGNES} éléments.")
    matrice = []
    for i, ligne in enumerate(lignes):
        if not isinstance(ligne, dict):
            raise DonneesInvalides(f"criteres[{i}] doit être un objet.")
        valeurs = []
        for cle in CRITERES:
            v = ligne.get(cle)
            # bool est un sous-type de int en Python : on le refuse explicitement
            if isinstance(v, bool) or not isinstance(v, (int, float)) or v != v:
                raise DonneesInvalides(f"criteres[{i}].{cle} doit être un nombre.")
            if not 0.0 <= float(v) <= 1.0:
                raise DonneesInvalides(f"criteres[{i}].{cle} doit être compris entre 0 et 1.")
            valeurs.append(float(v))
        matrice.append(valeurs)
    return np.asarray(matrice, dtype=np.float32)


def predire(modele, lignes):
    """Retourne la liste des scores prédits (entre 0 et 1), dans l'ordre des lignes reçues."""
    x = valider(lignes)
    sorties = modele.predict(x, verbose=0).reshape(-1)
    return [round(float(min(1.0, max(0.0, s))), 4) for s in sorties]


if __name__ == "__main__":
    if len(sys.argv) != 4:
        print("Usage : python predict.py <skills_match> <experience_match> <education_match>  (valeurs entre 0 et 1)")
        sys.exit(1)
    try:
        ligne = dict(zip(CRITERES, (float(a) for a in sys.argv[1:])))
        score = predire(charger_modele(), [ligne])[0]
    except (ValueError, FileNotFoundError) as erreur:
        print(f"Erreur : {erreur}")
        sys.exit(1)
    print(f"Score de compatibilité : {score * 100:.1f} %")
