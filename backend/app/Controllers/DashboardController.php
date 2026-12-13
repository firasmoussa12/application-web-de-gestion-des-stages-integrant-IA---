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
use App\Models\Message;
use App\Models\Notification;
use App\Models\Reunion;
use App\Models\Stagiaire;
use App\Models\Sujet;
use App\Models\SujetEtape;
use App\Models\Tache;
use App\Models\TacheCommentaire;
use App\Services\ProgressionService;

/** Indicateurs des trois tableaux de bord (toutes les valeurs sont calculées depuis MySQL). */
final class DashboardController extends Controller
{
    private function db(): \PDO
    {
        return Database::connexion();
    }

    /** Activité hebdomadaire (8 semaines) : tâches validées et livrables déposés. */
    private function activiteHebdo(array $stagiaireIds): array
    {
        $semaines = [];
        for ($i = 7; $i >= 0; $i--) {
            $lundi = date('Y-m-d', strtotime("monday this week -$i week"));
            $semaines[$lundi] = ['semaine' => $lundi, 'tachesValidees' => 0, 'livrables' => 0, 'tachesSoumises' => 0];
        }
        if ($stagiaireIds === []) {
            return array_values($semaines);
        }
        $in = implode(',', array_fill(0, count($stagiaireIds), '?'));
        $debut = array_key_first($semaines);
        $requetes = [
            'tachesValidees' => "SELECT DATE(date_validation - INTERVAL WEEKDAY(date_validation) DAY) AS s, COUNT(*) n FROM taches WHERE stagiaire_id IN ($in) AND statut = 'terminee' AND date_validation >= ? GROUP BY s",
            'tachesSoumises' => "SELECT DATE(date_soumission - INTERVAL WEEKDAY(date_soumission) DAY) AS s, COUNT(*) n FROM taches WHERE stagiaire_id IN ($in) AND date_soumission >= ? GROUP BY s",
            'livrables' => "SELECT DATE(created_at - INTERVAL WEEKDAY(created_at) DAY) AS s, COUNT(*) n FROM livrables WHERE stagiaire_id IN ($in) AND created_at >= ? GROUP BY s",
        ];
        foreach ($requetes as $cle => $sql) {
            $stmt = $this->db()->prepare($sql);
            $stmt->execute([...array_values($stagiaireIds), $debut]);
            foreach ($stmt->fetchAll() as $l) {
                if (isset($semaines[$l['s']])) {
                    $semaines[$l['s']][$cle] = (int)$l['n'];
                }
            }
        }
        return array_values($semaines);
    }

    // ================================================================ Encadreur
    public function encadreur(Request $r): Response
    {
        $u = $r->utilisateur();
        $ids = Affectation::stagiairesActifsIds($u['id']);
        $stagiaires = Stagiaire::parIds($ids);
        $progressions = (new ProgressionService())->pour($ids);
        $taches = Tache::compteurs($ids);
        $livrables = Livrable::compteurs($ids);

        $resume = array_map(function ($s) use ($progressions) {
            $sujets = Sujet::deStagiaire((int)$s['id']);
            return [
                'id' => (int)$s['id'],
                'nom' => $s['prenom'] . ' ' . $s['nom'],
                'filiere' => $s['filiere_nom'],
                'statutStage' => $s['statut_stage'],
                'sujet' => $sujets[0]['titre'] ?? null,
                'progression' => $progressions[(int)$s['id']],
                'derniereActivite' => $s['derniere_activite'],
            ];
        }, $stagiaires);

        $aValider = array_values(array_filter(Tache::deStagiaires($ids), fn($t) => $t['statut'] === 'en_attente_validation'));
        $livrablesAExaminer = array_values(array_filter(Livrable::deStagiaires($ids), fn($l) => $l['statut'] === 'depose'));

        return $this->ok([
            'encadreur' => Encadreur::versApi(Encadreur::detail($u['id'])),
            'indicateurs' => [
                'stagiaires' => count($ids),
                'stagesEnCours' => count(array_filter($stagiaires, fn($s) => $s['statut_stage'] === 'en_cours')),
                'stagesTermines' => count(array_filter($stagiaires, fn($s) => $s['statut_stage'] === 'termine')),
                'livrablesRecus' => $livrables['recus'],
                'livrablesEnAttente' => $livrables['en_attente'],
                'tachesTotal' => $taches['total'],
                'tachesTerminees' => $taches['terminees'],
                'tachesEnRetard' => $taches['en_retard'],
                'tachesAValider' => $taches['en_attente_validation'],
                'progressionMoyenne' => ProgressionService::moyenne($progressions),
                'messagesNonLus' => Message::nonLus($u),
            ],
            'tachesParStatut' => $taches['par_statut'],
            'stagiaires' => $resume,
            'prochainesReunions' => Reunion::prochaines('encadreur', $u['id'], 6),
            'tachesAValider' => array_slice($aValider, 0, 8),
            'livrablesAExaminer' => array_slice($livrablesAExaminer, 0, 8),
            'echeances' => array_slice(Tache::echeances($ids, 21), 0, 10),
            'activiteHebdo' => $this->activiteHebdo($ids),
            'activitesRecentes' => $this->activitesDe($ids, 10),
        ]);
    }

    private function activitesDe(array $ids, int $limite): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db()->prepare("SELECT * FROM historique_activites WHERE stagiaire_id IN ($in) AND sensible = 0 ORDER BY id DESC LIMIT " . (int)$limite);
        $stmt->execute(array_values($ids));
        return array_map([HistoriqueActivite::class, 'versApi'], $stmt->fetchAll());
    }

    // ================================================================ Stagiaire
    public function stagiaire(Request $r): Response
    {
        $u = $r->utilisateur();
        $id = $u['id'];
        $stagiaire = StagiaireController::enrichir([Stagiaire::detail($id)])[0];
        $sujets = Sujet::deStagiaire($id);
        $etapes = SujetEtape::parSujets(array_map(fn($s) => (int)$s['id'], $sujets));
        $encadreurs = array_map(fn($eid) => Encadreur::versApi(Encadreur::detail($eid), false), Affectation::encadreursActifsIds($id));
        $taches = Tache::deStagiaire($id);
        $livrables = Livrable::deStagiaire($id);
        $dernieres = [];
        foreach ($livrables as $l) {
            $dernieres[$l['type']] ??= $l; // liste triée par version décroissante
        }
        $evaluations = Evaluation::deStagiaire($id, true);

        return $this->ok([
            'stagiaire' => $stagiaire,
            'encadreurs' => $encadreurs,
            'sujets' => array_map(fn($s) => Sujet::versApi($s, $etapes[(int)$s['id']] ?? []), $sujets),
            'progression' => $stagiaire['progression'],
            'progressionParEtape' => (new ProgressionService())->parEtape($id),
            'taches' => [
                'parStatut' => Tache::compteurs([$id])['par_statut'],
                'aFaire' => array_values(array_filter($taches, fn($t) => in_array($t['statut'], ['a_faire', 'en_cours', 'a_corriger'], true))),
            ],
            'echeances' => Tache::echeances([$id], 90),
            'prochainesReunions' => Reunion::prochaines('stagiaire', $id, 5),
            'commentaires' => TacheCommentaire::derniersPourStagiaire($id, 6),
            'livrables' => array_values($dernieres),
            'evaluations' => ['nombre' => count($evaluations), 'derniere' => $evaluations[0] ?? null],
            'notificationsNonLues' => Notification::nonLues($u),
            'messagesNonLus' => Message::nonLus($u),
            'activites' => HistoriqueActivite::deStagiaire($id, 15),
        ]);
    }

    // ================================================================ Administrateur
    public function admin(Request $r): Response
    {
        $db = $this->db();
        $val = fn(string $sql) => (int)$db->query($sql)->fetchColumn();

        $stagiaires = $db->query(
            "SELECT COUNT(*) total, SUM(statut = 'accepte') acceptes, SUM(statut = 'en_attente') attente, SUM(statut = 'refuse') refuses,
                    SUM(statut = 'accepte' AND statut_stage = 'en_cours') en_cours, SUM(statut = 'accepte' AND statut_stage = 'termine') termines,
                    SUM(statut = 'accepte' AND statut_stage = 'non_demarre') non_demarres, SUM(statut = 'accepte' AND statut_stage = 'suspendu') suspendus
             FROM stagiaires"
        )->fetch();
        $encadreurs = $db->query(
            'SELECT COUNT(*) total, SUM(actif = 1 AND password IS NOT NULL) actifs, SUM(password IS NULL) a_activer, SUM(actif = 0 AND password IS NOT NULL) desactives FROM encadreurs'
        )->fetch();
        $evaluations = $db->query('SELECT COUNT(*) n, ROUND(AVG(note_globale), 2) moyenne, SUM(publiee) publiees FROM evaluations')->fetch();
        $acceptes = array_map('intval', array_column($db->query("SELECT id FROM stagiaires WHERE statut = 'accepte'")->fetchAll(), 'id'));
        $progressions = (new ProgressionService())->pour($acceptes);
        $taches = Tache::compteurs($acceptes);

        $notes = array_fill_keys(['0-8', '8-10', '10-12', '12-14', '14-16', '16-20'], 0);
        foreach ($db->query('SELECT note_globale FROM evaluations')->fetchAll() as $l) {
            $n = (float)$l['note_globale'];
            $cle = $n < 8 ? '0-8' : ($n < 10 ? '8-10' : ($n < 12 ? '10-12' : ($n < 14 ? '12-14' : ($n < 16 ? '14-16' : '16-20'))));
            $notes[$cle]++;
        }

        return $this->ok([
            'stagiaires' => array_map('intval', $stagiaires),
            'encadreurs' => array_map('intval', $encadreurs),
            'sujets' => [
                'total' => $val('SELECT COUNT(*) FROM sujets'),
                'disponibles' => $val("SELECT COUNT(*) FROM sujets WHERE stagiaire_id IS NULL AND statut_validation = 'approuve'"),
                'attribues' => $val('SELECT COUNT(*) FROM sujets WHERE stagiaire_id IS NOT NULL'),
                'proposes' => Sujet::nbProposes(),
            ],
            'affectations' => [
                'actives' => $val('SELECT COUNT(*) FROM affectations WHERE date_fin IS NULL'),
                'stagiairesSansEncadreur' => $val("SELECT COUNT(*) FROM stagiaires s WHERE s.statut = 'accepte' AND NOT EXISTS (SELECT 1 FROM affectations a WHERE a.stagiaire_id = s.id AND a.date_fin IS NULL)"),
            ],
            'taches' => ['total' => $taches['total'], 'terminees' => $taches['terminees'], 'enRetard' => $taches['en_retard'], 'parStatut' => $taches['par_statut']],
            'livrables' => Livrable::compteurs($acceptes),
            'evaluations' => [
                'total' => (int)$evaluations['n'],
                'publiees' => (int)$evaluations['publiees'],
                'moyenne' => $evaluations['moyenne'] !== null ? (float)$evaluations['moyenne'] : null,
                'distribution' => $notes,
            ],
            'progressionMoyenne' => ProgressionService::moyenne($progressions),
            'chargeEncadreurs' => (new AdminController())->donneesCharge(),
            'activiteHebdo' => $this->activiteHebdo($acceptes),
            'activitesRecentes' => HistoriqueActivite::journal(null, null, false, 8),
        ]);
    }
}
