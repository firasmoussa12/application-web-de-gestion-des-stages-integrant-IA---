<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\AccessControl;
use App\Validators\Validator;

/** Contrôleur de base : validation, réponses JSON, contrôle d'accès aux ressources. */
abstract class Controller
{
    protected function valider(array $donnees, array $regles, array $libelles = []): array
    {
        return Validator::valider($donnees, $regles, $libelles);
    }

    protected function ok(mixed $data = null, ?string $message = null): Response
    {
        return Response::json($data, 200, $message);
    }

    protected function cree(mixed $data, ?string $message = null): Response
    {
        return Response::cree($data, $message);
    }

    protected function acces(): AccessControl
    {
        return new AccessControl();
    }

    /** Vérifie que l'utilisateur peut consulter ce stagiaire (anti-IDOR). */
    protected function exigerAccesStagiaire(Request $r, int $stagiaireId): void
    {
        $this->acces()->exigerAccesStagiaire($r->utilisateur(), $stagiaireId);
    }
}
