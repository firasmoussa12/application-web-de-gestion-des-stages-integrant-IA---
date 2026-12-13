<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Affectation;
use App\Models\Evaluation;
use App\Services\EvaluationService;
use App\Services\Journal;
use App\Services\NotificationService;

/**
 * Évaluations : 8 critères notés sur 20, note globale calculée par le serveur
 * (moyenne), appréciation, recommandations, publication au stagiaire, export PDF.
 */
final class EvaluationController extends Controller
{
    /** Stagiaire : uniquement les évaluations publiées. */
    public function parStagiaire(Request $r): Response
    {
        $u = $r->utilisateur();
        return $this->ok(Evaluation::deStagiaire($r->paramId(), $u['role'] === 'stagiaire'));
    }

    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        return $this->ok($u['role'] === 'admin'
            ? Evaluation::toutes()
            : Evaluation::toutes(Affectation::stagiairesActifsIds($u['id'])));
    }

    private function lire(Request $r): array
    {
        $regles = [
            'type' => 'required|in:intermediaire,finale',
            'appreciation' => 'required|string|min:10|max:5000',
            'recommandations' => 'nullable|string|max:5000',
            'publier' => 'nullable|bool',
        ];
        $libelles = ['type' => "Type d'évaluation", 'appreciation' => 'Appréciation générale', 'recommandations' => 'Recommandations'];
        $criteres = is_array($r->input('criteres')) ? $r->input('criteres') : [];
        $reglesCriteres = [];
        foreach (Evaluation::CRITERES as $col => $libelle) {
            $reglesCriteres[Evaluation::cleApi($col)] = 'required|numeric|between:0,20';
            $libelles[Evaluation::cleApi($col)] = $libelle;
        }
        $d = $this->valider($r->corps(), $regles, $libelles);
        $notes = $this->valider($criteres, $reglesCriteres, $libelles);
        $colonnes = [];
        foreach (Evaluation::CRITERES as $col => $libelle) {
            $colonnes[$col] = $notes[Evaluation::cleApi($col)];
        }
        return [
            'type' => $d['type'],
            'appreciation' => $d['appreciation'],
            'recommandations' => $d['recommandations'] ?? null,
            'note_globale' => EvaluationService::noteGlobale($colonnes),
            'publier' => (bool)($d['publier'] ?? false),
        ] + $colonnes;
    }

    private function charger(Request $r): array
    {
        $e = Evaluation::trouver($r->paramId());
        if ($e === null) {
            throw HttpException::notFound('Évaluation introuvable.');
        }
        return $e;
    }

    public function store(Request $r): Response
    {
        $u = $r->utilisateur();
        $sid = $r->paramId();
        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->lire($r);
        $publier = $d['publier'];
        unset($d['publier']);
        $id = Evaluation::inserer($d + [
            'stagiaire_id' => $sid,
            'encadreur_id' => $u['id'],
            'publiee' => $publier ? 1 : 0,
            'publiee_le' => $publier ? date('Y-m-d H:i:s') : null,
        ]);
        Journal::enregistrer($u, 'evaluation_creee', 'Évaluation ' . ($d['type'] === 'finale' ? 'finale' : 'intermédiaire') . " saisie ({$d['note_globale']}/20)", 'evaluation', $id, $sid);
        if ($publier) {
            $this->notifierPublication($sid, (float)$d['note_globale']);
        }
        return $this->cree(Evaluation::detailApi($id), $publier ? 'Évaluation enregistrée et publiée.' : 'Évaluation enregistrée (brouillon).');
    }

    public function update(Request $r): Response
    {
        $u = $r->utilisateur();
        $e = $this->charger($r);
        $sid = (int)$e['stagiaire_id'];
        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->lire($r);
        $publier = $d['publier'];
        unset($d['publier']);
        if ($publier && !(bool)$e['publiee']) {
            $d['publiee'] = 1;
            $d['publiee_le'] = date('Y-m-d H:i:s');
        }
        Evaluation::modifier((int)$e['id'], $d);
        Journal::enregistrer($u, 'evaluation_modifiee', "Évaluation modifiée ({$d['note_globale']}/20)", 'evaluation', (int)$e['id'], $sid);
        if ($publier || (bool)$e['publiee']) {
            $this->notifierPublication($sid, (float)$d['note_globale'], (bool)$e['publiee']);
        }
        return $this->ok(Evaluation::detailApi((int)$e['id']), 'Évaluation modifiée.');
    }

    /** PATCH /evaluations/{id}/publication { publiee } */
    public function publication(Request $r): Response
    {
        $u = $r->utilisateur();
        $e = $this->charger($r);
        $sid = (int)$e['stagiaire_id'];
        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->valider($r->corps(), ['publiee' => 'required|bool']);
        Evaluation::modifier((int)$e['id'], ['publiee' => $d['publiee'] ? 1 : 0, 'publiee_le' => $d['publiee'] ? date('Y-m-d H:i:s') : null]);
        Journal::enregistrer($u, $d['publiee'] ? 'evaluation_publiee' : 'evaluation_depubliee', $d['publiee'] ? 'Évaluation publiée' : 'Évaluation retirée', 'evaluation', (int)$e['id'], $sid);
        if ($d['publiee']) {
            $this->notifierPublication($sid, (float)$e['note_globale']);
        }
        return $this->ok(Evaluation::detailApi((int)$e['id']), $d['publiee'] ? 'Évaluation publiée au stagiaire.' : "L'évaluation n'est plus visible par le stagiaire.");
    }

    public function destroy(Request $r): Response
    {
        $u = $r->utilisateur();
        $e = $this->charger($r);
        $this->acces()->exigerEncadreurDe($u, (int)$e['stagiaire_id']);
        if ((bool)$e['publiee']) {
            throw HttpException::conflict("Une évaluation publiée ne peut pas être supprimée : retirez d'abord la publication.");
        }
        Evaluation::supprimer((int)$e['id']);
        Journal::enregistrer($u, 'evaluation_supprimee', 'Brouillon d\'évaluation supprimé', 'evaluation', (int)$e['id'], (int)$e['stagiaire_id']);
        return $this->ok(null, 'Brouillon supprimé.');
    }

    /** GET /evaluations/{id}/pdf — fiche d'évaluation (le stagiaire n'accède qu'aux fiches publiées). */
    public function pdf(Request $r): Response
    {
        $u = $r->utilisateur();
        $e = $this->charger($r);
        $this->exigerAccesStagiaire($r, (int)$e['stagiaire_id']);
        if ($u['role'] === 'stagiaire' && !(bool)$e['publiee']) {
            throw HttpException::notFound('Évaluation introuvable.');
        }
        $api = Evaluation::detailApi((int)$e['id']);
        $nom = 'fiche_evaluation_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string)iconv('UTF-8', 'ASCII//TRANSLIT', (string)$api['stagiaireNom'])) . '_' . $e['id'] . '.pdf';
        return Response::binaire((new EvaluationService())->pdf($api), $nom, 'application/pdf', $r->query('telecharger') !== '1');
    }

    private function notifierPublication(int $stagiaireId, float $note, bool $modification = false): void
    {
        (new NotificationService())->notifierStagiaire(
            $stagiaireId,
            'evaluation',
            $modification ? 'Évaluation mise à jour' : 'Nouvelle évaluation publiée',
            'Note globale : ' . str_replace('.', ',', (string)round($note, 2)) . ' / 20',
            '/stagiaire/evaluations'
        );
    }
}
