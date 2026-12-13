<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Affectation;
use App\Models\Encadreur;
use App\Models\Stagiaire;
use App\Services\Journal;
use App\Services\NotificationService;

/** Affectation des stagiaires aux encadreurs (administrateur), avec historique. */
final class AffectationController extends Controller
{
    public function index(Request $r): Response
    {
        $s = $r->query('stagiaireId');
        $e = $r->query('encadreurId');
        return $this->ok(Affectation::historique(
            is_numeric($s) ? (int)$s : null,
            is_numeric($e) ? (int)$e : null
        ));
    }

    private function exigerEncadreurUtilisable(int $id): array
    {
        $e = Encadreur::detail($id);
        if ($e === null) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        if (!(bool)$e['actif'] && (bool)$e['compte_active']) {
            throw HttpException::conflict("Ce compte encadreur est désactivé : réactivez-le avant de lui affecter des stagiaires.");
        }
        return $e;
    }

    private function exigerStagiaireAccepte(int $id): void
    {
        if (!Stagiaire::existe($id)) {
            throw HttpException::notFound("Stagiaire #$id introuvable.");
        }
        if (!Stagiaire::estActif($id)) {
            throw HttpException::conflict(Stagiaire::nomComplet($id) . " n'est pas un stagiaire accepté.");
        }
    }

    /** POST /affectations { encadreurId, stagiaireIds: [..], forcer? } — affectation multiple. */
    public function store(Request $r): Response
    {
        $d = $this->valider($r->corps(), [
            'encadreurId' => 'required|id',
            'stagiaireIds' => 'required|array',
            'forcer' => 'nullable|bool',
        ], ['encadreurId' => 'Encadreur', 'stagiaireIds' => 'Stagiaires']);
        $ids = array_values(array_unique(array_map('intval', array_filter($d['stagiaireIds'], 'is_numeric'))));
        if ($ids === [] || count($ids) > 50) {
            throw HttpException::unprocessable('Sélectionnez entre 1 et 50 stagiaires.');
        }
        $e = $this->exigerEncadreurUtilisable($d['encadreurId']);
        foreach ($ids as $sid) {
            $this->exigerStagiaireAccepte($sid);
        }
        $nouveaux = array_values(array_filter($ids, fn($sid) => !Affectation::estActive($d['encadreurId'], $sid)));
        $apres = (int)$e['nb_stagiaires'] + count($nouveaux);
        if ($apres > (int)$e['capacite_max'] && empty($d['forcer'])) {
            throw new HttpException(409, "Capacité dépassée : {$e['prenom']} {$e['nom']} suivrait $apres stagiaires pour une capacité de {$e['capacite_max']}. Confirmez pour forcer l'affectation.", ['capacite' => (int)$e['capacite_max'], 'apres' => $apres]);
        }

        $u = $r->utilisateur();
        Database::transaction(function () use ($nouveaux, $d, $u) {
            foreach ($nouveaux as $sid) {
                Affectation::creer($d['encadreurId'], $sid, $u['id']);
                Database::connexion()->prepare("UPDATE stagiaires SET statut_stage = 'en_cours' WHERE id = ? AND statut_stage = 'non_demarre'")->execute([$sid]);
            }
        });

        $notif = new NotificationService();
        $nomEnc = $e['prenom'] . ' ' . $e['nom'];
        foreach ($nouveaux as $sid) {
            $nomStag = Stagiaire::nomComplet($sid);
            Journal::enregistrer($u, 'affectation', "$nomStag affecté(e) à $nomEnc", 'affectation', null, $sid);
            $notif->notifierStagiaire($sid, 'affectation', 'Encadreur assigné', "$nomEnc suivra votre stage.", '/dashboard');
            $notif->notifier('encadreur', $d['encadreurId'], 'affectation', 'Nouveau stagiaire affecté', "$nomStag vous a été affecté(e).", '/encadreur/stagiaires/' . $sid);
        }
        $deja = count($ids) - count($nouveaux);
        return $this->cree(
            ['affectes' => $nouveaux, 'dejaAffectes' => $deja],
            count($nouveaux) . ' stagiaire(s) affecté(s)' . ($deja ? " ($deja déjà suivi(s) par cet encadreur)" : '') . '.'
        );
    }

    /** POST /affectations/reaffectation { stagiaireId, ancienEncadreurId, nouveauEncadreurId, motif? } */
    public function reaffecter(Request $r): Response
    {
        $d = $this->valider($r->corps(), [
            'stagiaireId' => 'required|id',
            'ancienEncadreurId' => 'required|id',
            'nouveauEncadreurId' => 'required|id',
            'motif' => 'nullable|string|max:255',
        ], ['motif' => 'Motif']);
        if ($d['ancienEncadreurId'] === $d['nouveauEncadreurId']) {
            throw HttpException::unprocessable('Choisissez un encadreur différent.');
        }
        $ancienne = Affectation::active($d['ancienEncadreurId'], $d['stagiaireId']);
        if ($ancienne === null) {
            throw HttpException::notFound("Aucune affectation active entre ce stagiaire et l'ancien encadreur.");
        }
        $nouveau = $this->exigerEncadreurUtilisable($d['nouveauEncadreurId']);
        if (Affectation::estActive($d['nouveauEncadreurId'], $d['stagiaireId'])) {
            throw HttpException::conflict('Ce stagiaire est déjà suivi par le nouvel encadreur.');
        }
        $u = $r->utilisateur();
        $motif = $d['motif'] ?: 'Réaffectation';
        Database::transaction(function () use ($ancienne, $d, $u, $motif) {
            Affectation::terminer((int)$ancienne['id'], $motif);
            Affectation::creer($d['nouveauEncadreurId'], $d['stagiaireId'], $u['id']);
        });
        $nomStag = Stagiaire::nomComplet($d['stagiaireId']);
        $nomNouveau = $nouveau['prenom'] . ' ' . $nouveau['nom'];
        Journal::enregistrer($u, 'reaffectation', "$nomStag réaffecté(e) de " . Encadreur::nomComplet($d['ancienEncadreurId']) . " à $nomNouveau ($motif)", 'affectation', (int)$ancienne['id'], $d['stagiaireId'], true);
        $notif = new NotificationService();
        $notif->notifierStagiaire($d['stagiaireId'], 'affectation', "Changement d'encadreur", "$nomNouveau suit désormais votre stage.", '/dashboard');
        $notif->notifier('encadreur', $d['nouveauEncadreurId'], 'affectation', 'Nouveau stagiaire affecté', "$nomStag vous a été affecté(e).", '/encadreur/stagiaires/' . $d['stagiaireId']);
        $notif->notifier('encadreur', $d['ancienEncadreurId'], 'affectation', 'Fin de suivi', "$nomStag a été réaffecté(e) à un autre encadreur.", '/encadreur/stagiaires');
        return $this->ok(null, "Stagiaire réaffecté à $nomNouveau.");
    }

    /** DELETE /affectations/{id} — termine l'affectation (l'historique est conservé). */
    public function destroy(Request $r): Response
    {
        $a = Affectation::trouver($r->paramId());
        if ($a === null || $a['date_fin'] !== null) {
            throw HttpException::notFound('Affectation active introuvable.');
        }
        $motif = $this->valider($r->corps(), ['motif' => 'nullable|string|max:255'])['motif'] ?? null;
        Affectation::terminer((int)$a['id'], $motif ?: "Fin d'affectation");
        $nomStag = Stagiaire::nomComplet((int)$a['stagiaire_id']);
        Journal::enregistrer($r->utilisateur(), 'fin_affectation', "Fin du suivi de $nomStag par " . Encadreur::nomComplet((int)$a['encadreur_id']), 'affectation', (int)$a['id'], (int)$a['stagiaire_id']);
        (new NotificationService())->notifier('encadreur', (int)$a['encadreur_id'], 'affectation', 'Fin de suivi', "$nomStag ne vous est plus affecté(e).", '/encadreur/stagiaires');
        return $this->ok(null, "Affectation terminée.");
    }
}
