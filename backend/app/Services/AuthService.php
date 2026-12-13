<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Session;
use App\Models\Admin;
use App\Models\Encadreur;
use App\Models\Stagiaire;

/**
 * Authentification des trois acteurs :
 *  - administrateur : identifiant ;
 *  - stagiaire      : email (inscription validée par l'administrateur) ;
 *  - encadreur      : email (compte créé ET activé par l'administrateur,
 *                     mot de passe initial défini par l'encadreur via un lien unique).
 *
 * Limitation des tentatives : 5 échecs / 15 min par compte+IP, 30 / 15 min par IP.
 */
final class AuthService
{
    private const FENETRE = 900;

    public function __construct(private RateLimiter $limiteur = new RateLimiter())
    {
    }

    public function connecter(string $identifiant, string $motDePasse, string $ip): array
    {
        $identifiant = trim($identifiant);
        if ($identifiant === '' || mb_strlen($identifiant) > 150 || $motDePasse === '' || strlen($motDePasse) > 256) {
            return ['resultat' => 'invalide'];
        }

        $cleCompte = RateLimiter::cle(mb_strtolower($identifiant), $ip);
        $cleIp = RateLimiter::cle('ip', $ip);
        if ($this->limiteur->depasse('login', $cleCompte, 5, self::FENETRE) || $this->limiteur->depasse('login_ip', $cleIp, 30, self::FENETRE)) {
            throw HttpException::tooMany('Trop de tentatives de connexion. Merci de patienter 15 minutes avant de réessayer.', self::FENETRE);
        }

        // 1. Administrateur
        $admin = Admin::parIdentifiant($identifiant);
        if ($admin && PasswordService::verifier($motDePasse, $admin['password'], fn($h) => Admin::changerMotDePasse((int)$admin['id'], $h))) {
            return $this->succes($cleCompte, 'admin', (int)$admin['id'], 'Administrateur');
        }

        $email = mb_strtolower($identifiant);

        // 2. Stagiaire
        $stagiaire = Stagiaire::parEmail($email);
        if ($stagiaire) {
            if (!PasswordService::verifier($motDePasse, $stagiaire['password'], fn($h) => Stagiaire::changerMotDePasse((int)$stagiaire['id'], $h))) {
                return $this->echec($cleCompte, $cleIp);
            }
            $this->limiteur->effacer('login', $cleCompte);
            if ($stagiaire['statut'] !== 'accepte') {
                return ['resultat' => $stagiaire['statut']]; // en_attente | refuse
            }
            return $this->succes($cleCompte, 'stagiaire', (int)$stagiaire['id'], $stagiaire['prenom'] . ' ' . $stagiaire['nom']);
        }

        // 3. Encadreur
        $encadreur = Encadreur::parEmail($email);
        if ($encadreur && $encadreur['password'] !== null) {
            if (!PasswordService::verifier($motDePasse, $encadreur['password'], fn($h) => Encadreur::changerMotDePasse((int)$encadreur['id'], $h))) {
                return $this->echec($cleCompte, $cleIp);
            }
            $this->limiteur->effacer('login', $cleCompte);
            if (!(bool)$encadreur['actif']) {
                return ['resultat' => 'desactive'];
            }
            Encadreur::marquerConnexion((int)$encadreur['id']);
            return $this->succes($cleCompte, 'encadreur', (int)$encadreur['id'], $encadreur['prenom'] . ' ' . $encadreur['nom']);
        }

        // Compte inconnu (ou encadreur non activé) : calcul factice, temps de réponse comparable
        PasswordService::hacher($motDePasse);
        return $this->echec($cleCompte, $cleIp);
    }

    private function succes(string $cleCompte, string $role, int $id, string $nom): array
    {
        $this->limiteur->effacer('login', $cleCompte);
        $csrf = Session::ouvrir($role, $id, $nom);
        Journal::enregistrer(['role' => $role, 'id' => $id, 'nom' => $nom], 'connexion', 'Connexion réussie', $role, $id, $role === 'stagiaire' ? $id : null, true);
        return ['resultat' => 'ok', 'role' => $role, 'id' => $id, 'nomAffiche' => $nom, 'csrfToken' => $csrf];
    }

    private function echec(string $cleCompte, string $cleIp): array
    {
        $this->limiteur->enregistrer('login', $cleCompte);
        $this->limiteur->enregistrer('login_ip', $cleIp);
        if (PHP_SAPI !== 'cli') {
            usleep(random_int(150000, 350000)); // ralentit la force brute
        }
        return ['resultat' => 'invalide'];
    }

    /** Mot de passe actuel de l'utilisateur connecté (modifications sensibles). */
    public function verifierMotDePasseActuel(array $u, mixed $saisi): void
    {
        if (!is_string($saisi) || $saisi === '' || strlen($saisi) > 256) {
            throw HttpException::unprocessable('Merci de saisir votre mot de passe actuel.', ['actuel' => 'Obligatoire.']);
        }
        $hash = match ($u['role']) {
            'admin' => Admin::hashMotDePasse($u['id']),
            'stagiaire' => Stagiaire::hashMotDePasse($u['id']),
            'encadreur' => Encadreur::hashMotDePasse($u['id']),
        };
        if ($hash === null || !password_verify($saisi, $hash)) {
            if (PHP_SAPI !== 'cli') {
                usleep(random_int(150000, 300000));
            }
            throw HttpException::unprocessable('Le mot de passe actuel est incorrect.', ['actuel' => 'Incorrect.']);
        }
    }

    public function changerMotDePasse(string $role, int $id, string $nouveau): void
    {
        $hash = PasswordService::hacher($nouveau);
        match ($role) {
            'admin' => Admin::changerMotDePasse($id, $hash),
            'stagiaire' => Stagiaire::changerMotDePasse($id, $hash),
            'encadreur' => Encadreur::changerMotDePasse($id, $hash),
        };
        if ($role !== 'admin') {
            (new TokenService())->consommer($role, $id);
        }
    }
}
