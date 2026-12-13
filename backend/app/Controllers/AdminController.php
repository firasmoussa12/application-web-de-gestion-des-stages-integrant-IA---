<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\Affectation;
use App\Models\Encadreur;
use App\Models\Evaluation;
use App\Models\HistoriqueActivite;
use App\Models\Livrable;
use App\Models\Stagiaire;
use App\Services\ProgressionService;

/** Supervision globale : journal, avancement des stages, charge des encadreurs. */
final class AdminController extends Controller
{
    /** GET /admin/journal?action=&role=&sensibles=1 */
    public function journal(Request $r): Response
    {
        $action = $r->query('action');
        $role = $r->query('role');
        return $this->ok([
            'entrees' => HistoriqueActivite::journal(
                is_string($action) && preg_match('/^[a-z_]{1,60}$/', $action) ? $action : null,
                in_array($role, ['admin', 'encadreur', 'stagiaire', 'systeme'], true) ? $role : null,
                $r->query('sensibles') === '1',
                400
            ),
            'actions' => HistoriqueActivite::actions(),
        ]);
    }

    /** Charge de travail : stagiaires suivis, capacité, tâches à valider, livrables en attente. */
    public function donneesCharge(): array
    {
        $res = [];
        foreach (Encadreur::liste() as $e) {
            $ids = Affectation::stagiairesActifsIds((int)$e['id']);
            $in = $ids ? implode(',', array_fill(0, count($ids), '?')) : null;
            $aValider = 0;
            if ($in) {
                $stmt = Database::connexion()->prepare("SELECT COUNT(*) FROM taches WHERE stagiaire_id IN ($in) AND statut = 'en_attente_validation'");
                $stmt->execute($ids);
                $aValider = (int)$stmt->fetchColumn();
            }
            $res[] = [
                'id' => (int)$e['id'],
                'nom' => $e['prenom'] . ' ' . $e['nom'],
                'etatCompte' => Encadreur::versApi($e)['etatCompte'],
                'stagiaires' => count($ids),
                'capacite' => (int)$e['capacite_max'],
                'tauxCharge' => (int)$e['capacite_max'] > 0 ? (int)round(100 * count($ids) / (int)$e['capacite_max']) : 0,
                'tachesAValider' => $aValider,
                'livrablesEnAttente' => Livrable::compteurs($ids)['en_attente'],
            ];
        }
        return $res;
    }

    public function chargeEncadreurs(Request $r): Response
    {
        return $this->ok($this->donneesCharge());
    }

    /** Avancement de chaque stage (stagiaires acceptés). */
    public function supervision(Request $r): Response
    {
        $lignes = array_values(array_filter(Stagiaire::liste(), fn($s) => $s['statut'] === 'accepte'));
        $enrichis = StagiaireController::enrichir($lignes);
        $evaluations = Evaluation::toutes();
        $derniereNote = [];
        foreach ($evaluations as $ev) {
            $derniereNote[$ev['stagiaireId']] ??= $ev['noteGlobale'];
        }
        $livrables = Livrable::tousAvecStagiaire();
        foreach ($enrichis as &$s) {
            $s['encadreurs'] = array_map(fn($id) => ['id' => $id, 'nom' => Encadreur::nomComplet($id)], $s['encadreurIds']);
            $s['derniereNote'] = $derniereNote[$s['id']] ?? null;
            $s['livrablesValides'] = count(array_filter($livrables, fn($l) => $l['stagiaireId'] === $s['id'] && $l['statut'] === 'valide'));
        }
        unset($s);
        return $this->ok($enrichis);
    }
}
