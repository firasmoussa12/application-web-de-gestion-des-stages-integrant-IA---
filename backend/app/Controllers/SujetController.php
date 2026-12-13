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
use App\Models\Filiere;
use App\Models\Stagiaire;
use App\Models\Sujet;
use App\Models\SujetEtape;
use App\Services\Journal;
use App\Services\NotificationService;
use App\Services\ProgressionService;

/**
 * Sujets de stage. L'administrateur garde le contrôle de l'affectation définitive ;
 * l'encadreur propose des sujets (soumis à validation), définit les étapes et les
 * recommandations pédagogiques pour ses stagiaires.
 */
final class SujetController extends Controller
{
    private function avecEtapes(array $lignes): array
    {
        $etapes = SujetEtape::parSujets(array_map(fn($l) => (int)$l['id'], $lignes));
        return array_map(fn($l) => Sujet::versApi($l, $etapes[(int)$l['id']] ?? []), $lignes);
    }

    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        $lignes = match ($u['role']) {
            'admin' => Sujet::tousPourAdmin(),
            'encadreur' => Sujet::pourEncadreur($u['id'], Affectation::stagiairesActifsIds($u['id'])),
            default => Sujet::pourStagiaire($u['id']),
        };
        $sujets = $this->avecEtapes($lignes);

        // Encadreur : avancement de chaque sujet affecté (à partir des tâches validées)
        if ($u['role'] === 'encadreur') {
            $ids = array_values(array_unique(array_filter(array_map(fn($s) => $s['stagiaireId'], $sujets))));
            $progressions = (new ProgressionService())->pour($ids);
            foreach ($sujets as &$s) {
                $s['progression'] = $s['stagiaireId'] !== null ? ($progressions[$s['stagiaireId']] ?? null) : null;
                $s['stagiaireNom'] = $s['stagiaireId'] !== null ? Stagiaire::nomComplet($s['stagiaireId']) : null;
            }
            unset($s);
        }
        return $this->ok($sujets);
    }

    private function charger(int $id): array
    {
        $s = Sujet::detail($id);
        if ($s === null) {
            throw HttpException::notFound('Sujet introuvable.');
        }
        return $s;
    }

    private function encadreurPeutGerer(array $u, array $sujet): bool
    {
        return $u['role'] === 'encadreur' && (
            (int)($sujet['propose_par'] ?? 0) === $u['id']
            || ($sujet['stagiaire_id'] !== null && Affectation::estActive($u['id'], (int)$sujet['stagiaire_id']))
        );
    }

    private function exigerLecture(array $u, array $sujet): void
    {
        $ok = match ($u['role']) {
            'admin' => true,
            'encadreur' => $this->encadreurPeutGerer($u, $sujet),
            default => (int)($sujet['stagiaire_id'] ?? 0) === $u['id'] || ($sujet['stagiaire_id'] === null && $sujet['statut_validation'] === 'approuve'),
        };
        if (!$ok) {
            throw HttpException::forbidden("Vous n'avez pas accès à ce sujet.");
        }
    }

    public function show(Request $r): Response
    {
        $s = $this->charger($r->paramId());
        $this->exigerLecture($r->utilisateur(), $s);
        return $this->ok(Sujet::versApi($s, SujetEtape::deSujet((int)$s['id'])));
    }

    private function lire(Request $r): array
    {
        $d = $this->valider($r->corps(), [
            'titre' => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'objectifs' => 'nullable|string|max:5000',
            'competencesRequises' => 'nullable',
            'recommandations' => 'nullable|string|max:5000',
            'filiereId' => 'nullable|id',
        ], ['titre' => 'Titre du sujet', 'description' => 'Description', 'objectifs' => 'Objectifs', 'recommandations' => 'Recommandations', 'filiereId' => 'Filière']);
        if ($d['filiereId'] !== null && !Filiere::existe($d['filiereId'])) {
            throw HttpException::unprocessable('La filière choisie est introuvable.');
        }
        return [
            'titre' => $d['titre'],
            'description' => $d['description'] ?? '',
            'objectifs' => $d['objectifs'] ?? null,
            'competences_requises' => self::competences($d['competencesRequises'] ?? null),
            'recommandations' => $d['recommandations'] ?? null,
            'filiere_id' => $d['filiereId'] ?? null,
        ];
    }

    /** Liste de compétences (tableau ou texte) -> une par ligne. */
    private static function competences(mixed $v): ?string
    {
        $liste = is_array($v) ? $v : Sujet::listeCompetences(is_string($v) ? $v : null);
        $liste = array_slice(array_values(array_unique(array_filter(array_map(
            fn($c) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$c) ?? ''), 0, 80),
            array_filter($liste, 'is_scalar')
        )))), 0, 40);
        return $liste === [] ? null : implode("\n", $liste);
    }

    public function store(Request $r): Response
    {
        $u = $r->utilisateur();
        $d = $this->lire($r);
        if ($u['role'] === 'encadreur') {
            if (!Encadreur::permission($u['id'], 'peut_proposer_sujets')) {
                throw HttpException::forbidden("L'administrateur ne vous a pas autorisé à proposer des sujets.");
            }
            $d += ['statut_validation' => 'propose', 'propose_par' => $u['id']];
        }
        $id = Sujet::inserer($d);
        if ($u['role'] === 'encadreur') {
            Journal::enregistrer($u, 'sujet_propose', "Sujet proposé : « {$d['titre']} »", 'sujet', $id);
            (new NotificationService())->notifierAdmins('sujet', 'Nouveau sujet proposé', "{$u['nom']} propose « {$d['titre']} ».", '/sujets');
            return $this->cree(Sujet::versApi(Sujet::detail($id)), "Sujet proposé : il sera visible après validation par l'administrateur.");
        }
        Journal::enregistrer($u, 'sujet_cree', "Sujet créé : « {$d['titre']} »", 'sujet', $id);
        return $this->cree(Sujet::versApi(Sujet::detail($id)), 'Sujet ajouté.');
    }

    public function update(Request $r): Response
    {
        $u = $r->utilisateur();
        $s = $this->charger($r->paramId());
        $d = $this->lire($r);
        if ($u['role'] === 'encadreur') {
            if ((int)($s['propose_par'] ?? 0) !== $u['id'] || $s['statut_validation'] === 'approuve') {
                throw HttpException::forbidden("Seules vos propositions non encore validées sont modifiables. Pour un sujet validé, utilisez les objectifs, étapes et recommandations.");
            }
            $d['statut_validation'] = 'propose'; // une proposition refusée puis corrigée est resoumise
            $d['motif_refus'] = null;
        }
        Sujet::modifier((int)$s['id'], $d);
        Journal::enregistrer($u, 'sujet_modifie', "Sujet modifié : « {$d['titre']} »", 'sujet', (int)$s['id']);
        return $this->ok(Sujet::versApi(Sujet::detail((int)$s['id']), SujetEtape::deSujet((int)$s['id'])), 'Sujet modifié.');
    }

    public function destroy(Request $r): Response
    {
        $u = $r->utilisateur();
        $s = $this->charger($r->paramId());
        if ($u['role'] === 'encadreur' && ((int)($s['propose_par'] ?? 0) !== $u['id'] || $s['statut_validation'] === 'approuve')) {
            throw HttpException::forbidden('Vous ne pouvez supprimer que vos propositions non validées.');
        }
        Sujet::supprimer((int)$s['id']);
        Journal::enregistrer($u, 'sujet_supprime', "Sujet supprimé : « {$s['titre']} »", 'sujet', (int)$s['id'], null, true);
        return $this->ok(null, 'Sujet supprimé.');
    }

    /** PATCH /sujets/{id}/validation { decision: approuve|refuse, motif? } (administrateur) */
    public function validation(Request $r): Response
    {
        $s = $this->charger($r->paramId());
        $d = $this->valider($r->corps(), ['decision' => 'required|in:approuve,refuse', 'motif' => 'nullable|string|max:500'], ['decision' => 'Décision', 'motif' => 'Motif']);
        if ($d['decision'] === 'refuse' && empty($d['motif'])) {
            throw HttpException::unprocessable('Indiquez le motif du refus.', ['motif' => 'Motif obligatoire.']);
        }
        Sujet::modifier((int)$s['id'], ['statut_validation' => $d['decision'], 'motif_refus' => $d['decision'] === 'refuse' ? $d['motif'] : null]);
        $approuve = $d['decision'] === 'approuve';
        Journal::enregistrer($r->utilisateur(), 'sujet_' . $d['decision'], ($approuve ? 'Sujet approuvé' : 'Sujet refusé') . " : « {$s['titre']} »", 'sujet', (int)$s['id']);
        if ($s['propose_par'] !== null) {
            (new NotificationService())->notifier('encadreur', (int)$s['propose_par'], 'sujet',
                $approuve ? 'Sujet approuvé' : 'Sujet refusé',
                "« {$s['titre']} »" . ($approuve ? ' est désormais disponible.' : ' : ' . $d['motif']), '/encadreur/sujets');
        }
        return $this->ok(Sujet::versApi(Sujet::detail((int)$s['id'])), $approuve ? 'Sujet approuvé.' : 'Sujet refusé.');
    }

    /** PATCH /sujets/{id}/attribution { stagiaireId | null } — affectation définitive (administrateur). */
    public function attribution(Request $r): Response
    {
        $s = $this->charger($r->paramId());
        $d = $this->valider($r->corps(), ['stagiaireId' => 'nullable|id'], ['stagiaireId' => 'Stagiaire']);
        $u = $r->utilisateur();
        $notif = new NotificationService();

        if (($d['stagiaireId'] ?? null) === null) {
            if ($s['stagiaire_id'] !== null) {
                Sujet::modifier((int)$s['id'], ['stagiaire_id' => null]);
                Journal::enregistrer($u, 'sujet_retire', "Sujet « {$s['titre']} » retiré", 'sujet', (int)$s['id'], (int)$s['stagiaire_id']);
                $notif->notifierStagiaire((int)$s['stagiaire_id'], 'sujet', 'Sujet retiré', "« {$s['titre']} » ne vous est plus attribué.", '/dashboard');
            }
            return $this->ok(null, 'Sujet retiré : il redevient disponible.');
        }

        $sid = $d['stagiaireId'];
        if (!Stagiaire::estActif($sid)) {
            throw HttpException::conflict("Le sujet ne peut être attribué qu'à un stagiaire accepté.");
        }
        if ($s['statut_validation'] !== 'approuve') {
            throw HttpException::conflict("Ce sujet doit d'abord être approuvé.");
        }
        if ($s['stagiaire_id'] !== null && (int)$s['stagiaire_id'] !== $sid) {
            throw HttpException::conflict('Ce sujet est déjà attribué à un autre stagiaire.');
        }
        Database::transaction(function () use ($s, $sid) {
            Sujet::modifier((int)$s['id'], ['stagiaire_id' => $sid]);
            Database::connexion()->prepare("UPDATE stagiaires SET statut_stage = 'en_cours' WHERE id = ? AND statut_stage = 'non_demarre'")->execute([$sid]);
        });
        Journal::enregistrer($u, 'sujet_attribue', "Sujet « {$s['titre']} » attribué à " . Stagiaire::nomComplet($sid), 'sujet', (int)$s['id'], $sid);
        $notif->notifierStagiaire($sid, 'sujet', 'Sujet de stage attribué', "« {$s['titre']} »", '/dashboard');
        $notif->notifierEncadreursDe($sid, 'sujet', 'Sujet attribué à votre stagiaire', Stagiaire::nomComplet($sid) . " : « {$s['titre']} »", '/encadreur/stagiaires/' . $sid);
        return $this->ok(Sujet::versApi(Sujet::detail((int)$s['id'])), 'Sujet attribué.');
    }

    private function exigerGestion(array $u, array $s): void
    {
        if ($u['role'] !== 'admin' && !$this->encadreurPeutGerer($u, $s)) {
            throw HttpException::forbidden("Seul l'encadreur du stagiaire concerné (ou l'auteur de la proposition) peut modifier ce sujet.");
        }
    }

    /** PUT /sujets/{id}/etapes { etapes: [{ id?, titre, description }] } */
    public function etapes(Request $r): Response
    {
        $u = $r->utilisateur();
        $s = $this->charger($r->paramId());
        $this->exigerGestion($u, $s);
        $brut = $r->input('etapes', []);
        if (!is_array($brut) || count($brut) > 30) {
            throw HttpException::unprocessable('30 étapes au maximum.');
        }
        $etapes = [];
        foreach (array_values($brut) as $i => $e) {
            $v = $this->valider(is_array($e) ? $e : [], [
                'id' => 'nullable|id', 'titre' => 'required|string|max:200', 'description' => 'nullable|string|max:2000',
            ], ['titre' => 'Titre de l\'étape ' . ($i + 1), 'description' => 'Description']);
            $etapes[] = ['id' => $v['id'] ?? null, 'titre' => $v['titre'], 'description' => $v['description'] ?? null];
        }
        Database::transaction(fn() => SujetEtape::synchroniser((int)$s['id'], $etapes));
        Journal::enregistrer($u, 'etapes_sujet', count($etapes) . " étape(s) définie(s) pour « {$s['titre']} »", 'sujet', (int)$s['id'], $s['stagiaire_id'] !== null ? (int)$s['stagiaire_id'] : null);
        if ($s['stagiaire_id'] !== null && $u['role'] === 'encadreur') {
            (new NotificationService())->notifierStagiaire((int)$s['stagiaire_id'], 'sujet', 'Étapes du stage mises à jour', "« {$s['titre']} »", '/dashboard');
        }
        return $this->ok(SujetEtape::deSujet((int)$s['id']), 'Étapes enregistrées.');
    }

    /** PATCH /sujets/{id}/pedagogie { objectifs, competencesRequises, recommandations } */
    public function pedagogie(Request $r): Response
    {
        $u = $r->utilisateur();
        $s = $this->charger($r->paramId());
        $this->exigerGestion($u, $s);
        $d = $this->valider($r->corps(), [
            'objectifs' => 'nullable|string|max:5000',
            'competencesRequises' => 'nullable',
            'recommandations' => 'nullable|string|max:5000',
        ], ['objectifs' => 'Objectifs', 'recommandations' => 'Recommandations pédagogiques']);
        Sujet::modifier((int)$s['id'], [
            'objectifs' => $d['objectifs'] ?? null,
            'competences_requises' => self::competences($d['competencesRequises'] ?? null),
            'recommandations' => $d['recommandations'] ?? null,
        ]);
        Journal::enregistrer($u, 'pedagogie_sujet', "Objectifs et recommandations mis à jour pour « {$s['titre']} »", 'sujet', (int)$s['id'], $s['stagiaire_id'] !== null ? (int)$s['stagiaire_id'] : null);
        if ($s['stagiaire_id'] !== null && $u['role'] === 'encadreur') {
            (new NotificationService())->notifierStagiaire((int)$s['stagiaire_id'], 'sujet', 'Recommandations de votre encadreur', "Objectifs et recommandations mis à jour pour « {$s['titre']} ».", '/dashboard');
        }
        return $this->ok(Sujet::versApi(Sujet::detail((int)$s['id']), SujetEtape::deSujet((int)$s['id'])), 'Informations pédagogiques enregistrées.');
    }
}
