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
use App\Models\HistoriqueActivite;
use App\Models\Livrable;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Stagiaire;
use App\Services\FileService;
use App\Services\Journal;
use App\Services\NotificationService;
use App\Services\PasswordService;
use App\Services\ProgressionService;
use App\Services\QuestionSecuriteService;
use App\Validators\Validator;

/** Stagiaires : inscription publique, gestion par l'administrateur, consultation selon le rôle. */
final class StagiaireController extends Controller
{
    private const LIBELLES = ['nom' => 'Nom', 'prenom' => 'Prénom', 'email' => 'Email', 'filiereId' => 'Filière', 'telephone' => 'Téléphone'];

    /** Ajoute progression et encadreurs affectés aux lignes. */
    public static function enrichir(array $lignes): array
    {
        $ids = array_map(fn($l) => (int)$l['id'], $lignes);
        $progressions = (new ProgressionService())->pour($ids);
        $carte = Affectation::carteActive();
        return array_map(fn($l) => Stagiaire::versApi($l) + [
            'encadreurIds' => $carte[(int)$l['id']] ?? [],
            'progression' => $progressions[(int)$l['id']] ?? ProgressionService::calculer(0, 0, 0),
        ], $lignes);
    }

    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        $lignes = match ($u['role']) {
            'admin' => Stagiaire::liste(),
            'encadreur' => Stagiaire::parIds(Affectation::stagiairesActifsIds($u['id'])),
            default => array_filter([Stagiaire::detail($u['id'])]),
        };
        return $this->ok(self::enrichir(array_values($lignes)));
    }

    public function show(Request $r): Response
    {
        $ligne = Stagiaire::detail($r->paramId());
        if ($ligne === null) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
        return $this->ok(self::enrichir([$ligne])[0]);
    }

    private function lire(array $corps, bool $mdpObligatoire): array
    {
        $d = $this->valider($corps, [
            'nom' => 'required|string|max:100',
            'prenom' => 'required|string|max:100',
            'email' => 'required|string|max:100|email',
            'filiereId' => 'required|id',
            'telephone' => 'nullable|string|max:30|telephone',
        ], self::LIBELLES);
        $mdp = $corps['password'] ?? '';
        if ($mdpObligatoire || (is_string($mdp) && $mdp !== '')) {
            Validator::exigerMotDePasse($mdp, null, false);
            $d['password'] = $mdp;
        }
        if (!Filiere::existe($d['filiereId'])) {
            throw HttpException::unprocessable('La filière choisie est introuvable.', ['filiereId' => 'Filière introuvable.']);
        }
        return $d;
    }

    private function exigerEmailLibre(string $email, int $ignorerId = 0): void
    {
        if (Stagiaire::emailPris($email, $ignorerId) || Encadreur::emailPris($email)) {
            throw HttpException::conflict('Cette adresse email est déjà utilisée par un autre compte.');
        }
    }

    /**
     * POST /api/inscription (public, multipart) : informations + CV + question de sécurité.
     * Statut « en attente » jusqu'à la validation par l'administrateur.
     */
    public function inscription(Request $r): Response
    {
        FileService::verifierTailleRequete();
        $d = $this->lire($r->corps(), true);
        [$question, $hash] = QuestionSecuriteService::lire($r->input('question'), $r->input('reponse'));
        $cv = $r->fichier('cv');
        if ($cv === null) {
            throw HttpException::unprocessable('Merci de déposer votre CV (PDF, DOCX ou DOC, 5 Mo maximum).', ['cv' => 'CV obligatoire.']);
        }
        $this->exigerEmailLibre($d['email']);

        $fichiers = new FileService();
        $chemin = null;
        try {
            $id = Database::transaction(function () use ($d, $question, $hash, $cv, $fichiers, &$chemin) {
                $id = Stagiaire::inserer([
                    'nom' => $d['nom'], 'prenom' => $d['prenom'], 'filiere_id' => $d['filiereId'], 'email' => $d['email'],
                    'telephone' => $d['telephone'] ?? null, 'password' => PasswordService::hacher($d['password']), 'statut' => 'en_attente',
                ]);
                QuestionSecuriteService::enregistrer('stagiaire', $id, $question, $hash);
                $chemin = $fichiers->enregistrer($cv, 'cv', $id, ['pdf', 'docx', 'doc'], 5)['chemin'];
                Stagiaire::modifier($id, ['cv' => $chemin]);
                return $id;
            });
        } catch (\Throwable $e) {
            $fichiers->supprimer($chemin);
            throw $e;
        }
        $nom = $d['prenom'] . ' ' . $d['nom'];
        Journal::enregistrer(['role' => 'stagiaire', 'id' => $id, 'nom' => $nom], 'inscription', "Demande d'inscription de $nom", 'stagiaire', $id, $id);
        (new NotificationService())->notifierAdmins('inscription', "Nouvelle demande d'inscription", "$nom attend votre validation.", '/inscriptions');
        return $this->cree(['id' => $id, 'statut' => 'en_attente'], "Votre demande d'inscription a été envoyée.");
    }

    /** Création directe par l'administrateur (statut accepté). */
    public function store(Request $r): Response
    {
        $d = $this->lire($r->corps(), true);
        $this->exigerEmailLibre($d['email']);
        $id = Stagiaire::inserer([
            'nom' => $d['nom'], 'prenom' => $d['prenom'], 'filiere_id' => $d['filiereId'], 'email' => $d['email'],
            'telephone' => $d['telephone'] ?? null, 'password' => PasswordService::hacher($d['password']), 'statut' => 'accepte',
        ]);
        Journal::enregistrer($r->utilisateur(), 'stagiaire_cree', "Stagiaire {$d['prenom']} {$d['nom']} créé", 'stagiaire', $id, $id);
        return $this->cree(self::enrichir([Stagiaire::detail($id)])[0], 'Stagiaire ajouté.');
    }

    public function update(Request $r): Response
    {
        $id = $r->paramId();
        $existant = Stagiaire::detail($id);
        if ($existant === null) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
        $d = $this->lire($r->corps(), false);
        $this->exigerEmailLibre($d['email'], $id);
        $statut = $r->input('statut', $existant['statut']);
        if (!in_array($statut, ['en_attente', 'accepte', 'refuse'], true)) {
            throw HttpException::unprocessable('Statut invalide.');
        }
        $maj = ['nom' => $d['nom'], 'prenom' => $d['prenom'], 'filiere_id' => $d['filiereId'], 'email' => $d['email'], 'telephone' => $d['telephone'] ?? null, 'statut' => $statut];
        if (isset($d['password'])) {
            $maj['password'] = PasswordService::hacher($d['password']);
        }
        Database::transaction(function () use ($id, $maj, $statut) {
            Stagiaire::modifier($id, $maj);
            if ($statut !== 'accepte') {
                Stagiaire::libererAffectations($id, 'Stagiaire non accepté');
            }
        });
        Journal::enregistrer($r->utilisateur(), 'stagiaire_modifie', "Stagiaire {$d['prenom']} {$d['nom']} modifié", 'stagiaire', $id, $id);
        return $this->ok(self::enrichir([Stagiaire::detail($id)])[0], 'Stagiaire modifié.');
    }

    /** PATCH /stagiaires/{id}/statut { statut: accepte|refuse|en_attente } */
    public function statut(Request $r): Response
    {
        $id = $r->paramId();
        if (!Stagiaire::existe($id)) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
        $d = $this->valider($r->corps(), ['statut' => 'required|in:accepte,refuse,en_attente'], ['statut' => 'Statut']);
        Database::transaction(function () use ($id, $d) {
            Stagiaire::modifier($id, ['statut' => $d['statut']]);
            if ($d['statut'] !== 'accepte') {
                Stagiaire::libererAffectations($id, $d['statut'] === 'refuse' ? 'Inscription refusée' : 'Inscription remise en attente');
            }
        });
        $libelle = ['accepte' => 'acceptée', 'refuse' => 'refusée', 'en_attente' => 'remise en attente'][$d['statut']];
        Journal::enregistrer($r->utilisateur(), 'inscription_' . $d['statut'], 'Inscription de ' . Stagiaire::nomComplet($id) . " $libelle", 'stagiaire', $id, $id, true);
        if ($d['statut'] === 'accepte') {
            (new NotificationService())->notifierStagiaire($id, 'inscription', 'Inscription validée', "Bienvenue ! Votre espace stagiaire est disponible.", '/dashboard');
        }
        return $this->ok(['statut' => $d['statut']], "Inscription $libelle.");
    }

    /** PATCH /stagiaires/{id}/stage — dates et statut du stage (administrateur). */
    public function stage(Request $r): Response
    {
        $id = $r->paramId();
        if (!Stagiaire::existe($id)) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
        $d = $this->valider($r->corps(), [
            'dateDebutStage' => 'nullable|date',
            'dateFinStage' => 'nullable|date',
            'statutStage' => 'required|in:non_demarre,en_cours,termine,suspendu',
        ], ['dateDebutStage' => 'Date de début', 'dateFinStage' => 'Date de fin', 'statutStage' => 'Statut du stage']);
        if ($d['dateDebutStage'] && $d['dateFinStage'] && $d['dateFinStage'] < $d['dateDebutStage']) {
            throw HttpException::unprocessable('La date de fin doit être postérieure à la date de début.', ['dateFinStage' => 'Date incohérente.']);
        }
        Stagiaire::modifier($id, ['date_debut_stage' => $d['dateDebutStage'], 'date_fin_stage' => $d['dateFinStage'], 'statut_stage' => $d['statutStage']]);
        Journal::enregistrer($r->utilisateur(), 'stage_modifie', 'Informations du stage mises à jour', 'stagiaire', $id, $id);
        (new NotificationService())->notifierStagiaire($id, 'stage', 'Informations de stage mises à jour', 'Dates ou statut de votre stage modifiés par l\'administration.', '/dashboard');
        return $this->ok(self::enrichir([Stagiaire::detail($id)])[0], 'Stage mis à jour.');
    }

    /** Supprime le compte, ses fichiers (CV, toutes les versions des livrables) et ses messages. */
    public function destroy(Request $r): Response
    {
        $id = $r->paramId();
        $s = Stagiaire::trouver($id);
        if ($s === null) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
        $fichiers = array_merge(
            [$s['cv'], $s['rapport'], $s['projet_zip']],
            Livrable::fichiersDe($id),
            Message::piecesJointesDe('stagiaire', $id)
        );
        Database::transaction(function () use ($id) {
            Message::supprimerParticipant('stagiaire', $id);
            Notification::supprimerDe('stagiaire', $id);
            Stagiaire::supprimer($id); // cascade : tâches, livrables, évaluations, réunions, affectations…
        });
        $fs = new FileService();
        foreach (array_unique(array_filter($fichiers)) as $f) {
            $fs->supprimer($f);
        }
        Journal::enregistrer($r->utilisateur(), 'stagiaire_supprime', "Stagiaire {$s['prenom']} {$s['nom']} supprimé", 'stagiaire', $id, null, true);
        return $this->ok(null, 'Stagiaire supprimé.');
    }

    public function activites(Request $r): Response
    {
        return $this->ok(HistoriqueActivite::deStagiaire($r->paramId(), 60));
    }

    public function progression(Request $r): Response
    {
        $id = $r->paramId();
        $svc = new ProgressionService();
        return $this->ok(['globale' => $svc->unique($id), 'parEtape' => $svc->parEtape($id)]);
    }
}
