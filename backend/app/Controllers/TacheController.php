<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Affectation;
use App\Models\Stagiaire;
use App\Models\Tache;
use App\Models\TacheCommentaire;
use App\Services\Journal;
use App\Services\NotificationService;
use App\Services\ProgressionService;

/**
 * Suivi des tâches. Cycle de vie :
 *   à faire -> en cours -> en attente de validation -> terminée
 *                               \-> à corriger -> en cours -> …
 * L'encadreur affecté crée, modifie, valide ou demande une correction ;
 * le stagiaire fait avancer ses tâches et les soumet pour validation.
 */
final class TacheController extends Controller
{
    private const LIBELLES = ['titre' => 'Titre', 'description' => 'Description', 'objectifs' => 'Objectifs', 'dateLimite' => 'Date limite', 'priorite' => 'Priorité', 'etapeId' => 'Étape', 'statut' => 'Statut'];
    private const STATUTS_FR = ['a_faire' => 'À faire', 'en_cours' => 'En cours', 'en_attente_validation' => 'En attente de validation', 'a_corriger' => 'À corriger', 'terminee' => 'Terminée'];

    public function index(Request $r): Response
    {
        return $this->ok(Tache::deStagiaire($r->paramId()));
    }

    public function mesTaches(Request $r): Response
    {
        return $this->ok(Tache::deStagiaires(Affectation::stagiairesActifsIds($r->utilisateur()['id'])));
    }

    /** Charge la tâche et vérifie l'accès à son stagiaire (anti-IDOR). */
    private function charger(Request $r): array
    {
        $t = Tache::trouver($r->paramId());
        if ($t === null) {
            throw HttpException::notFound('Tâche introuvable.');
        }
        $this->exigerAccesStagiaire($r, (int)$t['stagiaire_id']);
        return $t;
    }

    private function exigerEtapeDuStagiaire(?int $etapeId, int $stagiaireId): void
    {
        if ($etapeId === null) {
            return;
        }
        $ok = Database::connexion()->prepare('SELECT 1 FROM sujet_etapes e JOIN sujets s ON s.id = e.sujet_id WHERE e.id = ? AND s.stagiaire_id = ?');
        $ok->execute([$etapeId, $stagiaireId]);
        if (!$ok->fetchColumn()) {
            throw HttpException::unprocessable("L'étape choisie n'appartient pas au sujet de ce stagiaire.", ['etapeId' => 'Étape invalide.']);
        }
    }

    public function show(Request $r): Response
    {
        $t = $this->charger($r);
        return $this->ok(Tache::detailApi((int)$t['id']) + ['commentaires' => TacheCommentaire::deTache((int)$t['id'])]);
    }

    public function store(Request $r): Response
    {
        $u = $r->utilisateur();
        $stagiaireId = $r->paramId();
        $this->acces()->exigerEncadreurDe($u, $stagiaireId);
        $d = $this->valider($r->corps(), [
            'titre' => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'objectifs' => 'nullable|string|max:3000',
            'dateLimite' => 'nullable|date',
            'priorite' => 'required|in:' . implode(',', Tache::PRIORITES),
            'etapeId' => 'nullable|id',
        ], self::LIBELLES);
        $this->exigerEtapeDuStagiaire($d['etapeId'] ?? null, $stagiaireId);
        $id = Tache::inserer([
            'stagiaire_id' => $stagiaireId, 'encadreur_id' => $u['id'], 'etape_id' => $d['etapeId'] ?? null,
            'titre' => $d['titre'], 'description' => $d['description'] ?? null, 'objectifs' => $d['objectifs'] ?? null,
            'date_limite' => $d['dateLimite'] ?? null, 'priorite' => $d['priorite'],
        ]);
        Journal::enregistrer($u, 'tache_creee', "Tâche créée : « {$d['titre']} »", 'tache', $id, $stagiaireId);
        $echeance = !empty($d['dateLimite']) ? ' — échéance le ' . date('d/m/Y', strtotime($d['dateLimite'])) : '';
        (new NotificationService())->notifierStagiaire($stagiaireId, 'tache', 'Nouvelle tâche', "« {$d['titre']} »$echeance", '/stagiaire/taches');
        return $this->cree(Tache::detailApi($id), 'Tâche créée.');
    }

    /** PATCH /taches/{id} : encadreur = tous les champs ; stagiaire = statut à faire / en cours uniquement. */
    public function update(Request $r): Response
    {
        $u = $r->utilisateur();
        $t = $this->charger($r);
        $sid = (int)$t['stagiaire_id'];

        if ($u['role'] === 'stagiaire') {
            $d = $this->valider($r->corps(), ['statut' => 'required|in:a_faire,en_cours'], self::LIBELLES);
            if (in_array($t['statut'], ['terminee', 'en_attente_validation'], true)) {
                throw HttpException::conflict('Cette tâche est ' . mb_strtolower(self::STATUTS_FR[$t['statut']]) . ' : son statut ne peut plus être modifié par le stagiaire.');
            }
            Tache::modifier((int)$t['id'], ['statut' => $d['statut']]);
            Journal::enregistrer($u, 'tache_statut', "Tâche « {$t['titre']} » : " . self::STATUTS_FR[$d['statut']], 'tache', (int)$t['id'], $sid);
            return $this->ok(Tache::detailApi((int)$t['id']), 'Statut mis à jour.');
        }

        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->valider($r->corps(), [
            'titre' => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'objectifs' => 'nullable|string|max:3000',
            'dateLimite' => 'nullable|date',
            'priorite' => 'required|in:' . implode(',', Tache::PRIORITES),
            'etapeId' => 'nullable|id',
            'statut' => 'nullable|in:' . implode(',', Tache::STATUTS),
        ], self::LIBELLES);
        $this->exigerEtapeDuStagiaire($d['etapeId'] ?? null, $sid);
        $maj = [
            'titre' => $d['titre'], 'description' => $d['description'] ?? null, 'objectifs' => $d['objectifs'] ?? null,
            'date_limite' => $d['dateLimite'] ?? null, 'priorite' => $d['priorite'], 'etape_id' => $d['etapeId'] ?? null,
        ];
        if (!empty($d['statut']) && $d['statut'] !== $t['statut']) {
            $maj['statut'] = $d['statut'];
            $maj['date_validation'] = $d['statut'] === 'terminee' ? date('Y-m-d H:i:s') : null;
        }
        Tache::modifier((int)$t['id'], $maj);
        Journal::enregistrer($u, 'tache_modifiee', "Tâche modifiée : « {$d['titre']} »", 'tache', (int)$t['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'tache', 'Tâche modifiée', "« {$d['titre']} »", '/stagiaire/taches');
        return $this->ok(Tache::detailApi((int)$t['id']), 'Tâche modifiée.');
    }

    public function destroy(Request $r): Response
    {
        $u = $r->utilisateur();
        $t = $this->charger($r);
        $this->acces()->exigerEncadreurDe($u, (int)$t['stagiaire_id']);
        Tache::supprimer((int)$t['id']);
        Journal::enregistrer($u, 'tache_supprimee', "Tâche supprimée : « {$t['titre']} »", 'tache', (int)$t['id'], (int)$t['stagiaire_id']);
        return $this->ok(null, 'Tâche supprimée.');
    }

    /** POST /taches/{id}/soumission { commentaire? } — le stagiaire soumet son travail. */
    public function soumettre(Request $r): Response
    {
        $u = $r->utilisateur();
        $t = $this->charger($r);
        if (!in_array($t['statut'], ['a_faire', 'en_cours', 'a_corriger'], true)) {
            throw HttpException::conflict('Cette tâche est déjà ' . mb_strtolower(self::STATUTS_FR[$t['statut']]) . '.');
        }
        $d = $this->valider($r->corps(), ['commentaire' => 'nullable|string|max:3000'], ['commentaire' => 'Commentaire']);
        Database::transaction(function () use ($t, $u, $d) {
            Tache::modifier((int)$t['id'], ['statut' => 'en_attente_validation', 'date_soumission' => date('Y-m-d H:i:s')]);
            TacheCommentaire::ajouter((int)$t['id'], $u, 'soumission', $d['commentaire'] ?: 'Travail soumis pour validation.');
        });
        Journal::enregistrer($u, 'tache_soumise', "Tâche soumise pour validation : « {$t['titre']} »", 'tache', (int)$t['id'], (int)$t['stagiaire_id']);
        (new NotificationService())->notifierEncadreursDe((int)$t['stagiaire_id'], 'tache', 'Tâche à valider', Stagiaire::nomComplet((int)$t['stagiaire_id']) . " a soumis « {$t['titre']} ».", '/encadreur/stagiaires/' . $t['stagiaire_id']);
        return $this->ok(Tache::detailApi((int)$t['id']), 'Tâche soumise à votre encadreur.');
    }

    /** POST /taches/{id}/validation { decision: valider|corriger, commentaire } */
    public function validation(Request $r): Response
    {
        $u = $r->utilisateur();
        $t = $this->charger($r);
        $sid = (int)$t['stagiaire_id'];
        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->valider($r->corps(), ['decision' => 'required|in:valider,corriger', 'commentaire' => 'nullable|string|max:3000'], ['decision' => 'Décision', 'commentaire' => 'Commentaire']);
        if ($t['statut'] === 'terminee') {
            throw HttpException::conflict('Cette tâche est déjà validée.');
        }
        $valider = $d['decision'] === 'valider';
        if (!$valider && empty($d['commentaire'])) {
            throw HttpException::unprocessable('Expliquez la correction attendue.', ['commentaire' => 'Commentaire obligatoire pour une demande de correction.']);
        }
        Database::transaction(function () use ($t, $u, $d, $valider) {
            Tache::modifier((int)$t['id'], $valider
                ? ['statut' => 'terminee', 'date_validation' => date('Y-m-d H:i:s')]
                : ['statut' => 'a_corriger', 'date_validation' => null]);
            TacheCommentaire::ajouter((int)$t['id'], $u, $valider ? 'validation' : 'correction', $d['commentaire'] ?: 'Travail validé.');
        });
        Journal::enregistrer($u, $valider ? 'tache_validee' : 'tache_a_corriger', ($valider ? 'Tâche validée' : 'Correction demandée') . " : « {$t['titre']} »", 'tache', (int)$t['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'tache', $valider ? 'Tâche validée' : 'Correction demandée', "« {$t['titre']} »" . (!$valider ? ' : ' . mb_substr((string)$d['commentaire'], 0, 200) : ''), '/stagiaire/taches');
        return $this->ok(
            Tache::detailApi((int)$t['id']) + ['progression' => (new ProgressionService())->unique($sid)],
            $valider ? 'Tâche validée.' : 'Correction demandée au stagiaire.'
        );
    }

    public function commentaires(Request $r): Response
    {
        $t = $this->charger($r);
        return $this->ok(TacheCommentaire::deTache((int)$t['id']));
    }

    public function commenter(Request $r): Response
    {
        $u = $r->utilisateur();
        $t = $this->charger($r);
        $d = $this->valider($r->corps(), ['contenu' => 'required|string|max:3000'], ['contenu' => 'Commentaire']);
        TacheCommentaire::ajouter((int)$t['id'], $u, 'commentaire', $d['contenu']);
        $sid = (int)$t['stagiaire_id'];
        $notif = new NotificationService();
        if ($u['role'] === 'stagiaire') {
            $notif->notifierEncadreursDe($sid, 'commentaire', 'Nouveau commentaire', "{$u['nom']} sur « {$t['titre']} »", '/encadreur/stagiaires/' . $sid);
        } else {
            $notif->notifierStagiaire($sid, 'commentaire', 'Commentaire de votre encadreur', "Sur « {$t['titre']} »", '/stagiaire/taches');
        }
        return $this->cree(TacheCommentaire::deTache((int)$t['id']), 'Commentaire ajouté.');
    }
}
