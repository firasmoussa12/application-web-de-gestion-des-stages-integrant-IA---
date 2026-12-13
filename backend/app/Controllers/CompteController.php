<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Encadreur;
use App\Models\Stagiaire;
use App\Services\AuthService;
use App\Services\Journal;
use App\Services\QuestionSecuriteService;
use App\Validators\Validator;

/** Mon compte : profil, mot de passe, question de sécurité (3 rôles). */
final class CompteController extends Controller
{
    public function show(Request $r): Response
    {
        $u = $r->utilisateur();
        $profil = match ($u['role']) {
            'stagiaire' => Stagiaire::versApi(Stagiaire::detail($u['id']) ?? []),
            'encadreur' => Encadreur::versApi(Encadreur::detail($u['id']) ?? []),
            default => ['nom' => 'Administrateur'],
        };
        $question = $u['role'] === 'admin' ? null : QuestionSecuriteService::questionDe($u['role'], $u['id']);
        return $this->ok([
            'role' => $u['role'],
            'profil' => $profil,
            'questionDefinie' => $question !== null,
            'question' => $question,
            'questions' => QuestionSecuriteService::QUESTIONS,
        ]);
    }

    public function motDePasse(Request $r): Response
    {
        $u = $r->utilisateur();
        $auth = new AuthService();
        $auth->verifierMotDePasseActuel($u, $r->input('actuel'));
        $nouveau = Validator::exigerMotDePasse($r->input('nouveau'), $r->input('confirmation'));
        if (hash_equals((string)$r->input('actuel'), $nouveau)) {
            throw HttpException::unprocessable("Le nouveau mot de passe doit être différent de l'ancien.");
        }
        $auth->changerMotDePasse($u['role'], $u['id'], $nouveau);
        Journal::enregistrer($u, 'mot_de_passe_modifie', 'Modification du mot de passe', $u['role'], $u['id'], $u['role'] === 'stagiaire' ? $u['id'] : null, true);
        return $this->ok(null, 'Votre mot de passe a été modifié.');
    }

    public function question(Request $r): Response
    {
        $u = $r->utilisateur();
        if ($u['role'] === 'admin') {
            throw HttpException::forbidden("La question de sécurité ne concerne pas le compte administrateur.");
        }
        (new AuthService())->verifierMotDePasseActuel($u, $r->input('motDePasse'));
        [$question, $hash] = QuestionSecuriteService::lire($r->input('question'), $r->input('reponse'));
        QuestionSecuriteService::enregistrer($u['role'], $u['id'], $question, $hash);
        Journal::enregistrer($u, 'question_securite', 'Question de sécurité modifiée', $u['role'], $u['id'], null, true);
        return $this->ok(null, 'Votre question de sécurité a été enregistrée.');
    }

    /** Coordonnées modifiables par l'utilisateur lui-même (l'email reste géré par l'administrateur). */
    public function profil(Request $r): Response
    {
        $u = $r->utilisateur();
        if ($u['role'] === 'encadreur') {
            $d = $this->valider($r->corps(), [
                'telephone' => 'nullable|string|max:30|telephone',
                'fonction' => 'required|string|max:150',
                'specialite' => 'nullable|string|max:150',
                'bureau' => 'nullable|string|max:150',
            ], ['fonction' => 'Fonction', 'specialite' => 'Spécialité', 'bureau' => 'Bureau']);
            Encadreur::modifier($u['id'], $d);
            $donnees = Encadreur::versApi(Encadreur::detail($u['id']));
        } else {
            $d = $this->valider($r->corps(), ['telephone' => 'nullable|string|max:30|telephone']);
            Stagiaire::modifier($u['id'], $d);
            $donnees = Stagiaire::versApi(Stagiaire::detail($u['id']));
        }
        Session::renommer(trim($donnees['prenom'] . ' ' . $donnees['nom']));
        Journal::enregistrer($u, 'profil_modifie', 'Mise à jour du profil', $u['role'], $u['id'], $u['role'] === 'stagiaire' ? $u['id'] : null);
        return $this->ok($donnees, 'Profil mis à jour.');
    }
}
