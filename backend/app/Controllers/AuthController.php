<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Encadreur;
use App\Models\Stagiaire;
use App\Services\AuthService;
use App\Services\Journal;
use App\Services\NotificationService;
use App\Services\PasswordService;
use App\Services\QuestionSecuriteService;
use App\Services\RateLimiter;
use App\Services\TokenService;
use App\Validators\Validator;

/** Connexion, session, activation des comptes encadreurs, récupération du mot de passe. */
final class AuthController extends Controller
{
    /** POST /api/auth/login { username, password } */
    public function login(Request $r): Response
    {
        $identifiant = $r->input('username', $r->input('email', ''));
        $mdp = $r->input('password', '');
        if (!is_string($identifiant) || !is_string($mdp)) {
            return $this->ok(['resultat' => 'invalide']);
        }
        $res = (new AuthService())->connecter($identifiant, $mdp, $r->ip());
        if ($res['resultat'] !== 'ok') {
            return $this->ok(['resultat' => $res['resultat']]);
        }
        return $this->ok($this->etatSession($res['role'], $res['id'], $res['nomAffiche'], $res['csrfToken']) + ['resultat' => 'ok']);
    }

    private function etatSession(string $role, int $id, string $nom, ?string $csrf): array
    {
        return [
            'connecte' => true,
            'role' => $role,
            'id' => $id,
            'nomAffiche' => $nom,
            'stagiaireId' => $role === 'stagiaire' ? $id : null,
            'encadreurId' => $role === 'encadreur' ? $id : null,
            'csrfToken' => $csrf,
            'redirection' => match ($role) {
                'admin' => '/tableau-de-bord',
                'encadreur' => '/encadreur/dashboard',
                default => '/dashboard',
            },
        ];
    }

    /** GET /api/auth/me — restauration de la session au démarrage d'Angular. */
    public function me(Request $r): Response
    {
        $u = Session::utilisateur();
        if ($u === null) {
            return $this->ok(['connecte' => false, 'expiree' => Session::expiree()]);
        }
        $actif = match ($u['role']) {
            'stagiaire' => Stagiaire::estActif((int)$u['id']),
            'encadreur' => Encadreur::estActif((int)$u['id']),
            default => \App\Models\Admin::existe((int)$u['id']),
        };
        if (!$actif) {
            Session::detruire();
            return $this->ok(['connecte' => false, 'expiree' => false]);
        }
        return $this->ok($this->etatSession($u['role'], (int)$u['id'], (string)$u['nom'], Session::csrf()));
    }

    /** POST /api/auth/logout — destruction de la session côté serveur. */
    public function logout(Request $r): Response
    {
        $u = Session::utilisateur();
        if ($u !== null) {
            $attendu = Session::csrf();
            if (!is_string($attendu) || !hash_equals($attendu, (string)($r->entete('X-CSRF-Token') ?? ''))) {
                throw HttpException::forbidden('Jeton de sécurité invalide.');
            }
            Journal::enregistrer(['role' => $u['role'], 'id' => (int)$u['id'], 'nom' => $u['nom']], 'deconnexion', 'Déconnexion');
        }
        Session::detruire();
        return $this->ok(null, 'Vous êtes déconnecté.');
    }

    public function questions(Request $r): Response
    {
        return $this->ok(['questions' => QuestionSecuriteService::QUESTIONS]);
    }

    /** Étape 1 de la récupération : question associée à l'email (sans révéler si le compte existe). */
    public function questionRecuperation(Request $r): Response
    {
        $d = $this->valider($r->corps(), ['email' => 'required|string|max:150|email'], ['email' => 'Email']);
        $compte = QuestionSecuriteService::compte($d['email']);
        return $this->ok(['question' => $compte['question'] ?? QuestionSecuriteService::leurre($d['email'])]);
    }

    /** Étape 2 : bonne réponse -> jeton de réinitialisation à usage unique (15 min). */
    public function verifierReponse(Request $r): Response
    {
        $d = $this->valider($r->corps(), [
            'email' => 'required|string|max:150|email',
            'reponse' => 'required|string|max:200',
        ], ['email' => 'Email', 'reponse' => 'Réponse']);

        $limiteur = new RateLimiter();
        $fenetre = 1800;
        $cleCompte = RateLimiter::cle('recup', $d['email']);
        $cleIp = RateLimiter::cle('ip', $r->ip());
        if ($limiteur->depasse('recup_compte', $cleCompte, QuestionSecuriteService::MAX_ESSAIS, $fenetre) || $limiteur->depasse('recup_ip', $cleIp, 20, $fenetre)) {
            throw HttpException::tooMany('Trop de réponses incorrectes. Pour votre sécurité, réessayez dans 30 minutes.', $fenetre);
        }

        $compte = QuestionSecuriteService::compte($d['email']);
        $normalisee = QuestionSecuriteService::normaliser($d['reponse']);
        $hash = $compte['reponse_hash'] ?? PasswordService::hacher(bin2hex(random_bytes(8)));
        if ($compte === null || !password_verify($normalisee, $hash)) {
            $limiteur->enregistrer('recup_compte', $cleCompte);
            $limiteur->enregistrer('recup_ip', $cleIp);
            $restants = max(0, QuestionSecuriteService::MAX_ESSAIS - $limiteur->compter('recup_compte', $cleCompte, $fenetre));
            throw HttpException::unprocessable('Réponse incorrecte.' . ($restants > 0 ? " Il vous reste $restants essai(s)." : ''));
        }
        $limiteur->effacer('recup_compte', $cleCompte);

        $tokens = new TokenService();
        $token = $compte['role'] === 'stagiaire'
            ? $tokens->creerPourStagiaire((int)$compte['id'])
            : $tokens->creerPourEncadreur((int)$compte['id'], 'reinitialisation', '+15 minutes');
        return $this->ok(['token' => $token]);
    }

    /** POST /api/auth/reinitialisation { token, password, passwordConfirmation } */
    public function reinitialiser(Request $r): Response
    {
        $token = (string)$r->input('token', '');
        $mdp = Validator::exigerMotDePasse($r->input('password'), $r->input('passwordConfirmation'));
        $tokens = new TokenService();
        $compte = $tokens->trouver($token, 'reinitialisation');
        if ($compte === null) {
            throw HttpException::unprocessable('Ce lien de réinitialisation est invalide, expiré ou déjà utilisé. Merci de refaire une demande.');
        }
        Database::transaction(function () use ($compte, $mdp) {
            (new AuthService())->changerMotDePasse($compte['role'], $compte['id'], $mdp);
        });
        Journal::enregistrer(['role' => $compte['role'], 'id' => $compte['id']], 'mot_de_passe_reinitialise', 'Mot de passe réinitialisé (question de sécurité)', $compte['role'], $compte['id'], $compte['role'] === 'stagiaire' ? $compte['id'] : null, true);
        return $this->ok(null, 'Votre mot de passe a été réinitialisé avec succès.');
    }

    /** GET /api/auth/activation/{token} — vérifie le lien d'activation d'un encadreur. */
    public function infosActivation(Request $r): Response
    {
        $compte = (new TokenService())->trouver((string)$r->param('token'), 'activation');
        $e = $compte ? Encadreur::trouver($compte['id']) : null;
        if ($e === null) {
            throw HttpException::notFound("Ce lien d'activation est invalide ou a expiré. Demandez un nouveau lien à l'administrateur.");
        }
        return $this->ok([
            'prenom' => $e['prenom'],
            'nom' => $e['nom'],
            'email' => $e['email'],
            'questions' => QuestionSecuriteService::QUESTIONS,
        ]);
    }

    /**
     * POST /api/auth/activation { token, password, passwordConfirmation, question, reponse }
     * L'encadreur définit lui-même son mot de passe initial (jamais transmis par l'administrateur).
     */
    public function activer(Request $r): Response
    {
        $tokens = new TokenService();
        $compte = $tokens->trouver((string)$r->input('token', ''), 'activation');
        if ($compte === null) {
            throw HttpException::unprocessable("Ce lien d'activation est invalide ou a expiré. Demandez un nouveau lien à l'administrateur.");
        }
        $mdp = Validator::exigerMotDePasse($r->input('password'), $r->input('passwordConfirmation'));
        [$question, $hash] = QuestionSecuriteService::lire($r->input('question'), $r->input('reponse'));

        Database::transaction(function () use ($compte, $mdp, $question, $hash, $tokens) {
            Encadreur::modifier($compte['id'], ['password' => PasswordService::hacher($mdp), 'actif' => 1]);
            QuestionSecuriteService::enregistrer('encadreur', $compte['id'], $question, $hash);
            $tokens->consommer('encadreur', $compte['id']);
        });
        $nom = Encadreur::nomComplet($compte['id']);
        Journal::enregistrer(['role' => 'encadreur', 'id' => $compte['id'], 'nom' => $nom], 'compte_active', "Activation du compte encadreur ($nom)", 'encadreur', $compte['id'], null, true);
        (new NotificationService())->notifierAdmins('compte', 'Compte encadreur activé', "$nom a activé son compte.", '/encadreurs');
        return $this->ok(null, 'Votre compte est activé. Vous pouvez maintenant vous connecter.');
    }
}
