"""
Microservice Deep Learning (Flask) — appelé uniquement par le backend PHP.

    python app.py            # écoute par défaut sur http://127.0.0.1:5000

Routes :
    GET  /health   état du service et métriques du modèle (sans donnée personnelle)
    POST /predict  {"criteres": [{"skills_match": 0.8, "experience_match": 0.6, "education_match": 0.9}, ...]}
                   → {"scores": [0.764, ...], "modele": {...}}

Le modèle est chargé UNE SEULE FOIS au démarrage ; il n'est jamais réentraîné ici.
Le service ne reçoit que des nombres (aucun CV, aucun nom) et n'écoute que sur
127.0.0.1 par défaut. Si ML_SERVICE_TOKEN est défini, chaque requête doit fournir
l'en-tête X-ML-Token correspondant (même valeur que dans backend/.env).
"""

import hmac
import json
import os

from flask import Flask, jsonify, request

from predict import CHEMIN_MODELE, DonneesInvalides, charger_modele, predire

DOSSIER = os.path.dirname(os.path.abspath(__file__))
JETON = os.environ.get("ML_SERVICE_TOKEN", "").strip()

app = Flask(__name__)
app.config["MAX_CONTENT_LENGTH"] = 64 * 1024  # 100 lignes de 3 nombres tiennent largement

# ---- Chargement unique du modèle au démarrage ----
MODELE = charger_modele()
try:
    with open(os.path.join(DOSSIER, "metrics.json"), encoding="utf-8") as f:
        METRIQUES = json.load(f)
except (OSError, ValueError):
    METRIQUES = {}

INFOS_MODELE = {
    "nom": "mlp_compatibilite",
    "framework": "TensorFlow / Keras",
    "architecture": "3 → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)",
    "fichier": os.path.basename(CHEMIN_MODELE),
    "date_entrainement": METRIQUES.get("date_entrainement"),
    "mae_test": METRIQUES.get("test", {}).get("mae"),
    "dataset_synthetique": METRIQUES.get("dataset", {}).get("synthetique", True),
}


@app.before_request
def verifier_jeton():
    if JETON and not hmac.compare_digest(request.headers.get("X-ML-Token", ""), JETON):
        return jsonify(erreur="Jeton du service ML invalide."), 401
    return None


@app.get("/health")
def sante():
    return jsonify(statut="ok", modele=INFOS_MODELE, metriques=METRIQUES.get("test", {}))


@app.post("/predict")
def prediction():
    corps = request.get_json(silent=True)
    if not isinstance(corps, dict):
        return jsonify(erreur="Corps JSON attendu : {\"criteres\": [...]}"), 400
    try:
        scores = predire(MODELE, corps.get("criteres"))
    except DonneesInvalides as erreur:
        return jsonify(erreur=str(erreur)), 422
    return jsonify(scores=scores, modele=INFOS_MODELE)


@app.errorhandler(404)
def introuvable(_):
    return jsonify(erreur="Route inconnue."), 404


@app.errorhandler(405)
def methode(_):
    return jsonify(erreur="Méthode non autorisée."), 405


@app.errorhandler(413)
def trop_gros(_):
    return jsonify(erreur="Requête trop volumineuse."), 413


@app.errorhandler(500)
def erreur_interne(_):
    return jsonify(erreur="Erreur interne du service ML."), 500


if __name__ == "__main__":
    hote = os.environ.get("ML_SERVICE_HOST", "127.0.0.1")
    port = int(os.environ.get("ML_SERVICE_PORT", "5000"))
    print(f"Service Deep Learning prêt : http://{hote}:{port} (modèle {INFOS_MODELE['fichier']})")
    app.run(host=hote, port=port, debug=False, threaded=False)
