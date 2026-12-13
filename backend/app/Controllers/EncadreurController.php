<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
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
use App\Services\FileService;
use App\Services\Journal;
use App\Services\MailService;
use App\Services\ProgressionService;
use App\Services\TokenService;

/** Comptes encadreurs (administrateur) et espace « Mes stagiaires » (encadreur). */
final class EncadreurController extends Controller
{
    private const REGLES = [
        'nom' => 'required|string|max:100',
        'prenom' => 'required|string|max:100',
        'fonction' => 'required|string|max:150',
        'specialite' => 'nullable|string|max:150',
        'email' => 'required|string|max:150|email',
        'telephone' => 'nullable|string|max:30|telephone',
        'bureau' => 'nullable|string|max:150',
        'capaciteMax' => 'nullable|int|between:1,50',
    ];
    private const LIBELLES = ['nom' => 'Nom', 'prenom' => 'Prénom', 'fonction' => 'Fonction', 'specialite' => 'Spécialité', 'email' => 'Email', 'telephone' => 'Téléphone', 'bureau' => 'Bureau', 'capaciteMax' => 'Capacité'];

    private function formatComplet(array $ligne): array
    {
        $e = Encadreur::versApi($ligne);
        $e['stagiaireIds'] = Affectation::stagiairesActifsIds($e['id']);
        return $e;
    }

    /** admin : tous · stagiaire : ses encadreurs (coordonnées professionnelles) · encadreur : lui-même. */
    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        if ($u['role'] === 'admin') {
            return $this->ok(array_map(fn($l) => $this->formatComplet($l), Encadreur::liste()));
        }
        if ($u['role'] === 'encadreur') {
            return $this->ok([$this->formatComplet(Encadreur::detail($u['id']))]);
        }
        $liste = [];
        foreach (Affectation::encadreursActifsIds($u['id']) as $id) {
            if ($l = Encadreur::detail($id)) {
                $liste[] = Encadreur::versApi($l, false) + ['stagiaireIds' => [$u['id']]];
            }
        }
        return $this->ok($liste);
    }

    public function show(Request $r): Response
    {
        $ligne = Encadreur::detail($r->paramId());
        if ($ligne === null) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        return $this->ok($this->formatComplet($ligne) + ['affectations' => Affectation::historique(null, (int)$ligne['id'])]);
    }

    private function lire(Request $r, int $ignorerId = 0): array
    {
        $d = $this->valider($r->corps(), self::REGLES, self::LIBELLES);
        if (Encadreur::emailPris($d['email'], $ignorerId) || Stagiaire::emailPris($d['email'])) {
            throw HttpException::conflict('Cette adresse email est déjà utilisée par un autre compte.');
        }
        return [
            'nom' => $d['nom'], 'prenom' => $d['prenom'], 'fonction' => $d['fonction'], 'specialite' => $d['specialite'] ?? null,
            'email' => $d['email'], 'telephone' => $d['telephone'] ?? null, 'bureau' => $d['bureau'] ?? null,
            'capacite_max' => $d['capaciteMax'] ?? 6,
        ];
    }

    /** Lien d'activation (72 h) : l'encadreur choisit lui-même son mot de passe initial. */
    private function lien(int $id, string $type): array
    {
        $validite = $type === 'activation' ? '+72 hours' : '+24 hours';
        $token = (new TokenService())->creerPourEncadreur($id, $type, $validite);
        $chemin = $type === 'activation' ? '/activer-compte/' : '/reinitialiser-mot-de-passe/';
        $url = Config::get('app.frontend_url') . $chemin . $token;
        $e = Encadreur::trouver($id);
        $envoye = (new MailService())->envoyer(
            (string)$e['email'],
            $e['prenom'] . ' ' . $e['nom'],
            $type === 'activation' ? 'Activez votre compte encadreur' : 'Réinitialisation de votre mot de passe',
            "Bonjour {$e['prenom']},\n\n" . ($type === 'activation'
                ? "Un compte encadreur a été créé pour vous sur la plateforme de gestion des stages.\nDéfinissez votre mot de passe (lien valable 72 heures) :\n"
                : "Un lien de réinitialisation de votre mot de passe a été généré (valable 24 heures) :\n") . "$url\n"
        );
        return ['lien' => $url, 'type' => $type, 'expireDans' => $type === 'activation' ? '72 heures' : '24 heures', 'emailEnvoye' => $envoye];
    }

    public function store(Request $r): Response
    {
        $d = $this->lire($r);
        $id = Database::transaction(fn() => Encadreur::inserer($d + ['actif' => 0]));
        Journal::enregistrer($r->utilisateur(), 'encadreur_cree', "Compte encadreur créé : {$d['prenom']} {$d['nom']}", 'encadreur', $id, null, true);
        return $this->cree(
            ['encadreur' => $this->formatComplet(Encadreur::detail($id)), 'activation' => $this->lien($id, 'activation')],
            "Compte créé. Transmettez le lien d'activation à l'encadreur."
        );
    }

    public function update(Request $r): Response
    {
        $id = $r->paramId();
        if (!Encadreur::existe($id)) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        Encadreur::modifier($id, $this->lire($r, $id));
        Journal::enregistrer($r->utilisateur(), 'encadreur_modifie', 'Encadreur modifié : ' . Encadreur::nomComplet($id), 'encadreur', $id);
        return $this->ok($this->formatComplet(Encadreur::detail($id)), 'Encadreur modifié.');
    }

    /** PATCH /encadreurs/{id}/activation { actif } */
    public function activation(Request $r): Response
    {
        $id = $r->paramId();
        $e = Encadreur::trouver($id);
        if ($e === null) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        $d = $this->valider($r->corps(), ['actif' => 'required|bool']);
        if ($d['actif'] && $e['password'] === null) {
            throw HttpException::conflict("Ce compte n'est pas encore activé : l'encadreur doit d'abord définir son mot de passe avec le lien d'activation.");
        }
        Encadreur::modifier($id, ['actif' => $d['actif'] ? 1 : 0]);
        $nom = $e['prenom'] . ' ' . $e['nom'];
        Journal::enregistrer($r->utilisateur(), $d['actif'] ? 'encadreur_active' : 'encadreur_desactive', ($d['actif'] ? 'Réactivation' : 'Désactivation') . " du compte de $nom", 'encadreur', $id, null, true);
        return $this->ok($this->formatComplet(Encadreur::detail($id)), $d['actif'] ? 'Compte réactivé.' : 'Compte désactivé : l\'encadreur ne peut plus se connecter.');
    }

    /** PATCH /encadreurs/{id}/permissions { voirAnalyses, proposerSujets, capaciteMax } */
    public function permissions(Request $r): Response
    {
        $id = $r->paramId();
        if (!Encadreur::existe($id)) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        $d = $this->valider($r->corps(), [
            'voirAnalyses' => 'required|bool',
            'proposerSujets' => 'required|bool',
            'capaciteMax' => 'required|int|between:1,50',
        ], ['capaciteMax' => 'Capacité maximale']);
        Encadreur::modifier($id, [
            'peut_voir_analyses' => $d['voirAnalyses'] ? 1 : 0,
            'peut_proposer_sujets' => $d['proposerSujets'] ? 1 : 0,
            'capacite_max' => $d['capaciteMax'],
        ]);
        Journal::enregistrer($r->utilisateur(), 'permissions_modifiees', 'Permissions modifiées : ' . Encadreur::nomComplet($id), 'encadreur', $id, null, true);
        return $this->ok($this->formatComplet(Encadreur::detail($id)), 'Permissions enregistrées.');
    }

    /** Nouveau lien : activation (compte jamais activé) ou réinitialisation du mot de passe. */
    public function lienActivation(Request $r): Response
    {
        $id = $r->paramId();
        $e = Encadreur::trouver($id);
        if ($e === null) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        if (empty($e['email'])) {
            throw HttpException::unprocessable("Renseignez d'abord l'adresse email de l'encadreur (identifiant de connexion).");
        }
        $type = $e['password'] === null ? 'activation' : 'reinitialisation';
        Journal::enregistrer($r->utilisateur(), 'lien_' . $type, "Lien de $type généré pour {$e['prenom']} {$e['nom']}", 'encadreur', $id, null, true);
        return $this->ok($this->lien($id, $type), $type === 'activation' ? "Nouveau lien d'activation généré." : 'Lien de réinitialisation généré.');
    }

    public function destroy(Request $r): Response
    {
        $id = $r->paramId();
        $e = Encadreur::trouver($id);
        if ($e === null) {
            throw HttpException::notFound('Encadreur introuvable.');
        }
        $pieces = Message::piecesJointesDe('encadreur', $id);
        Database::transaction(function () use ($id) {
            Message::supprimerParticipant('encadreur', $id);
            Notification::supprimerDe('encadreur', $id);
            Encadreur::supprimer($id); // cascade : affectations, réunions ; SET NULL : tâches, évaluations, sujets proposés
        });
        $fs = new FileService();
        foreach ($pieces as $p) {
            $fs->supprimer($p);
        }
        Journal::enregistrer($r->utilisateur(), 'encadreur_supprime', "Encadreur {$e['prenom']} {$e['nom']} supprimé", 'encadreur', $id, null, true);
        return $this->ok(null, 'Encadreur supprimé.');
    }

    // =========================================================== Espace encadreur

    /** GET /api/encadreur/stagiaires — uniquement les stagiaires affectés. */
    public function mesStagiaires(Request $r): Response
    {
        $u = $r->utilisateur();
        $ids = Affectation::stagiairesActifsIds($u['id']);
        $lignes = StagiaireController::enrichir(Stagiaire::parIds($ids));
        $livrables = Livrable::deStagiaires($ids);
        foreach ($lignes as &$s) {
            $sujets = Sujet::deStagiaire($s['id']);
            $s['sujet'] = $sujets ? ['id' => (int)$sujets[0]['id'], 'titre' => $sujets[0]['titre']] : null;
            $s['livrablesEnAttente'] = count(array_filter($livrables, fn($l) => $l['stagiaireId'] === $s['id'] && $l['statut'] === 'depose'));
            $s['nbEvaluations'] = count(Evaluation::deStagiaire($s['id'], false));
        }
        unset($s);
        return $this->ok($lignes);
    }

    /** GET /api/encadreur/stagiaires/{id} — fiche complète (le middleware a vérifié l'affectation). */
    public function monStagiaire(Request $r): Response
    {
        $id = $r->paramId();
        $u = $r->utilisateur();
        $stagiaire = StagiaireController::enrichir([Stagiaire::detail($id)])[0];
        $sujets = Sujet::deStagiaire($id);
        $etapes = SujetEtape::parSujets(array_map(fn($s) => (int)$s['id'], $sujets));
        $progression = new ProgressionService();
        return $this->ok([
            'stagiaire' => $stagiaire,
            'sujets' => array_map(fn($s) => Sujet::versApi($s, $etapes[(int)$s['id']] ?? []), $sujets),
            'progressionParEtape' => $progression->parEtape($id),
            'taches' => Tache::deStagiaire($id),
            'livrables' => Livrable::deStagiaire($id),
            'evaluations' => Evaluation::deStagiaire($id, false),
            'reunions' => Reunion::pour('encadreur', $u['id'], $id),
            'activites' => HistoriqueActivite::deStagiaire($id, 40),
            'coEncadreurs' => array_values(array_map(
                fn($eid) => Encadreur::versApi(Encadreur::detail($eid), false),
                array_filter(Affectation::encadreursActifsIds($id), fn($eid) => $eid !== $u['id'])
            )),
            'permissions' => ['voirAnalyses' => Encadreur::permission($u['id'], 'peut_voir_analyses')],
        ]);
    }
}
