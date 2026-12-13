<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Reunion;
use App\Models\Stagiaire;
use App\Services\Journal;
use App\Services\NotificationService;

/** Planification des réunions encadreur / stagiaire (le stagiaire est notifié à chaque changement). */
final class ReunionController extends Controller
{
    private const REGLES = [
        'stagiaireId' => 'required|id',
        'titre' => 'required|string|max:200',
        'ordreDuJour' => 'nullable|string|max:5000',
        'debut' => 'required|datetime',
        'dureeMinutes' => 'required|int|between:15,480',
        'lieu' => 'nullable|string|max:200',
        'lienVisio' => 'nullable|string|max:500|url',
    ];
    private const LIBELLES = ['stagiaireId' => 'Stagiaire', 'titre' => 'Titre', 'ordreDuJour' => 'Ordre du jour', 'debut' => 'Date et heure', 'dureeMinutes' => 'Durée', 'lieu' => 'Lieu', 'lienVisio' => 'Lien de visioconférence'];

    public function index(Request $r): Response
    {
        $u = $r->utilisateur();
        $sid = $r->query('stagiaireId');
        $stagiaireId = is_numeric($sid) ? (int)$sid : null;
        if ($stagiaireId !== null) {
            $this->exigerAccesStagiaire($r, $stagiaireId);
        }
        return $this->ok(Reunion::pour($u['role'], $u['id'], $stagiaireId));
    }

    private function quand(string $debut): string
    {
        return date('d/m/Y à H:i', strtotime($debut));
    }

    public function store(Request $r): Response
    {
        $u = $r->utilisateur();
        $d = $this->valider($r->corps(), self::REGLES, self::LIBELLES);
        $this->acces()->exigerEncadreurDe($u, $d['stagiaireId']);
        if (strtotime($d['debut']) < time() - 300) {
            throw HttpException::unprocessable('La réunion doit être planifiée dans le futur.', ['debut' => 'Date passée.']);
        }
        $id = Reunion::inserer([
            'encadreur_id' => $u['id'], 'stagiaire_id' => $d['stagiaireId'], 'titre' => $d['titre'],
            'ordre_du_jour' => $d['ordreDuJour'] ?? null, 'debut' => $d['debut'], 'duree_minutes' => $d['dureeMinutes'],
            'lieu' => $d['lieu'] ?? null, 'lien_visio' => $d['lienVisio'] ?? null,
        ]);
        Journal::enregistrer($u, 'reunion_planifiee', "Réunion « {$d['titre']} » planifiée le " . $this->quand($d['debut']), 'reunion', $id, $d['stagiaireId']);
        (new NotificationService())->notifierStagiaire($d['stagiaireId'], 'reunion', 'Nouvelle réunion planifiée', "« {$d['titre']} » le " . $this->quand($d['debut']), '/stagiaire/reunions');
        return $this->cree(Reunion::detailApi($id), 'Réunion planifiée.');
    }

    /** Réunion de l'encadreur connecté, toujours affecté au stagiaire. */
    private function charger(Request $r): array
    {
        $u = $r->utilisateur();
        $reunion = Reunion::trouver($r->paramId());
        if ($reunion === null || (int)$reunion['encadreur_id'] !== $u['id']) {
            throw HttpException::notFound('Réunion introuvable.');
        }
        $this->acces()->exigerEncadreurDe($u, (int)$reunion['stagiaire_id']);
        return $reunion;
    }

    public function update(Request $r): Response
    {
        $u = $r->utilisateur();
        $reunion = $this->charger($r);
        if ($reunion['statut'] !== 'planifiee') {
            throw HttpException::conflict('Seule une réunion planifiée peut être modifiée.');
        }
        $d = $this->valider(['stagiaireId' => $reunion['stagiaire_id']] + $r->corps(), self::REGLES, self::LIBELLES);
        Reunion::modifier((int)$reunion['id'], [
            'titre' => $d['titre'], 'ordre_du_jour' => $d['ordreDuJour'] ?? null, 'debut' => $d['debut'],
            'duree_minutes' => $d['dureeMinutes'], 'lieu' => $d['lieu'] ?? null, 'lien_visio' => $d['lienVisio'] ?? null,
        ]);
        $sid = (int)$reunion['stagiaire_id'];
        Journal::enregistrer($u, 'reunion_modifiee', "Réunion « {$d['titre']} » modifiée", 'reunion', (int)$reunion['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'reunion', 'Réunion modifiée', "« {$d['titre']} » : désormais le " . $this->quand($d['debut']), '/stagiaire/reunions');
        return $this->ok(Reunion::detailApi((int)$reunion['id']), 'Réunion modifiée.');
    }

    public function annuler(Request $r): Response
    {
        $u = $r->utilisateur();
        $reunion = $this->charger($r);
        if ($reunion['statut'] !== 'planifiee') {
            throw HttpException::conflict('Cette réunion est déjà ' . ($reunion['statut'] === 'annulee' ? 'annulée' : 'terminée') . '.');
        }
        $d = $this->valider($r->corps(), ['motif' => 'nullable|string|max:500'], ['motif' => 'Motif']);
        Reunion::modifier((int)$reunion['id'], ['statut' => 'annulee', 'motif_annulation' => $d['motif'] ?? null]);
        $sid = (int)$reunion['stagiaire_id'];
        Journal::enregistrer($u, 'reunion_annulee', "Réunion « {$reunion['titre']} » annulée", 'reunion', (int)$reunion['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'reunion', 'Réunion annulée', "« {$reunion['titre']} » du " . $this->quand($reunion['debut']) . (!empty($d['motif']) ? ' — ' . $d['motif'] : ''), '/stagiaire/reunions');
        return $this->ok(Reunion::detailApi((int)$reunion['id']), 'Réunion annulée.');
    }

    /** PATCH /reunions/{id}/compte-rendu { compteRendu } — la réunion passe à « terminée ». */
    public function compteRendu(Request $r): Response
    {
        $u = $r->utilisateur();
        $reunion = $this->charger($r);
        if ($reunion['statut'] === 'annulee') {
            throw HttpException::conflict("Impossible d'ajouter un compte rendu à une réunion annulée.");
        }
        $d = $this->valider($r->corps(), ['compteRendu' => 'required|string|max:10000'], ['compteRendu' => 'Compte rendu']);
        Reunion::modifier((int)$reunion['id'], ['compte_rendu' => $d['compteRendu'], 'statut' => 'terminee']);
        $sid = (int)$reunion['stagiaire_id'];
        Journal::enregistrer($u, 'reunion_compte_rendu', "Compte rendu ajouté : « {$reunion['titre']} »", 'reunion', (int)$reunion['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'reunion', 'Compte rendu disponible', "« {$reunion['titre']} »", '/stagiaire/reunions');
        return $this->ok(Reunion::detailApi((int)$reunion['id']), 'Compte rendu enregistré.');
    }
}
