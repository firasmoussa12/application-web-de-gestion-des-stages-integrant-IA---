<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Models\Affectation;
use App\Models\Encadreur;
use App\Models\Stagiaire;

/**
 * Contrôle d'accès aux ressources (anti-IDOR), appliqué côté serveur
 * à CHAQUE requête — les guards Angular ne sont qu'un confort de navigation.
 *
 *  - administrateur : accès à tous les stagiaires ;
 *  - encadreur      : uniquement les stagiaires qui lui sont affectés
 *                     (affectation ACTIVE dans la table affectations) ;
 *  - stagiaire      : uniquement lui-même.
 */
final class AccessControl
{
    public function peutAccederStagiaire(array $u, int $stagiaireId): bool
    {
        return match ($u['role']) {
            'admin' => true,
            'stagiaire' => (int)$u['id'] === $stagiaireId,
            'encadreur' => Affectation::estActive((int)$u['id'], $stagiaireId),
            default => false,
        };
    }

    public function exigerAccesStagiaire(array $u, int $stagiaireId): void
    {
        if (!$this->peutAccederStagiaire($u, $stagiaireId)) {
            if ($u['role'] === 'encadreur') {
                Journal::enregistrer($u, 'acces_refuse', "Tentative d'accès au stagiaire #$stagiaireId non affecté", 'stagiaire', $stagiaireId, null, true);
            }
            throw HttpException::forbidden(
                $u['role'] === 'encadreur'
                    ? "Ce stagiaire ne vous est pas affecté."
                    : "Vous ne pouvez accéder qu'à vos propres données."
            );
        }
        if (!Stagiaire::existe($stagiaireId)) {
            throw HttpException::notFound('Stagiaire introuvable.');
        }
    }

    /** L'encadreur doit être affecté au stagiaire (actions d'encadrement). */
    public function exigerEncadreurDe(array $u, int $stagiaireId): void
    {
        if ($u['role'] !== 'encadreur' || !Affectation::estActive((int)$u['id'], $stagiaireId)) {
            throw HttpException::forbidden("Seul l'encadreur affecté à ce stagiaire peut effectuer cette action.");
        }
    }

    /**
     * Messagerie : qui peut écrire à qui ?
     *  - stagiaire <-> ses encadreurs (affectation active) ;
     *  - administrateur <-> tout encadreur actif / stagiaire accepté.
     */
    public function peutCommuniquer(array $u, string $roleCible, int $idCible): bool
    {
        if ($u['role'] === $roleCible && (int)$u['id'] === $idCible) {
            return false;
        }
        return match ($u['role']) {
            'admin' => ($roleCible === 'encadreur' && Encadreur::estActif($idCible))
                || ($roleCible === 'stagiaire' && Stagiaire::estActif($idCible)),
            'encadreur' => ($roleCible === 'stagiaire' && Affectation::estActive((int)$u['id'], $idCible))
                || $roleCible === 'admin',
            'stagiaire' => ($roleCible === 'encadreur' && Affectation::estActive($idCible, (int)$u['id']))
                || $roleCible === 'admin',
            default => false,
        };
    }
}
