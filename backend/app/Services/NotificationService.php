<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Admin;
use App\Models\Affectation;
use App\Models\Notification;

/** Création des notifications internes (cloche de l'interface). */
final class NotificationService
{
    public function notifier(string $role, int $id, string $type, string $titre, ?string $message = null, ?string $lien = null): void
    {
        Notification::inserer([
            'destinataire_role' => $role,
            'destinataire_id' => $id,
            'type' => mb_substr($type, 0, 40),
            'titre' => mb_substr($titre, 0, 200),
            'message' => $message !== null ? mb_substr($message, 0, 500) : null,
            'lien' => $lien !== null ? mb_substr($lien, 0, 255) : null,
        ]);
    }

    public function notifierStagiaire(int $stagiaireId, string $type, string $titre, ?string $message = null, ?string $lien = null): void
    {
        $this->notifier('stagiaire', $stagiaireId, $type, $titre, $message, $lien);
    }

    /** Tous les encadreurs actuellement affectés au stagiaire. */
    public function notifierEncadreursDe(int $stagiaireId, string $type, string $titre, ?string $message = null, ?string $lien = null): void
    {
        foreach (Affectation::encadreursActifsIds($stagiaireId) as $encadreurId) {
            $this->notifier('encadreur', $encadreurId, $type, $titre, $message, $lien);
        }
    }

    public function notifierAdmins(string $type, string $titre, ?string $message = null, ?string $lien = null): void
    {
        foreach (Admin::tousIds() as $id) {
            $this->notifier('admin', $id, $type, $titre, $message, $lien);
        }
    }
}
