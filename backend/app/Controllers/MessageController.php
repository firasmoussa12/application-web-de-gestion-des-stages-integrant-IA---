<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Admin;
use App\Models\Affectation;
use App\Models\Encadreur;
use App\Models\Message;
use App\Models\Stagiaire;
use App\Services\FileService;
use App\Services\NotificationService;

/**
 * Messagerie interne. Conversations limitées aux utilisateurs autorisés :
 * stagiaire <-> ses encadreurs, encadreur <-> ses stagiaires, administration <-> tous.
 */
final class MessageController extends Controller
{
    private const EXTENSIONS = ['pdf', 'docx', 'doc', 'zip', 'png', 'jpg', 'jpeg'];

    /** Interlocuteurs autorisés + non lus + dernier message. */
    public function contacts(Request $r): Response
    {
        $u = $r->utilisateur();
        $contacts = [];
        $ajouter = function (string $role, int $id, string $nom, ?string $sousTitre) use (&$contacts) {
            $contacts["$role:$id"] = ['role' => $role, 'id' => $id, 'nom' => $nom, 'sousTitre' => $sousTitre, 'nonLus' => 0, 'dernier' => null];
        };

        if ($u['role'] !== 'admin') {
            foreach (Admin::tousIds() as $id) {
                $ajouter('admin', $id, 'Administration', 'Service des stages');
            }
        }
        if ($u['role'] === 'stagiaire') {
            foreach (Affectation::encadreursActifsIds($u['id']) as $id) {
                $e = Encadreur::trouver($id);
                if ($e && (bool)$e['actif'] && $e['password'] !== null) {
                    $ajouter('encadreur', $id, $e['prenom'] . ' ' . $e['nom'], 'Encadreur · ' . $e['fonction']);
                }
            }
        } elseif ($u['role'] === 'encadreur') {
            foreach (Stagiaire::parIds(Affectation::stagiairesActifsIds($u['id'])) as $s) {
                $ajouter('stagiaire', (int)$s['id'], $s['prenom'] . ' ' . $s['nom'], 'Stagiaire · ' . $s['filiere_nom']);
            }
        } else {
            foreach (Encadreur::liste() as $e) {
                if ((bool)$e['actif'] && (bool)$e['compte_active']) {
                    $ajouter('encadreur', (int)$e['id'], $e['prenom'] . ' ' . $e['nom'], 'Encadreur · ' . $e['fonction']);
                }
            }
            foreach (Stagiaire::liste() as $s) {
                if ($s['statut'] === 'accepte') {
                    $ajouter('stagiaire', (int)$s['id'], $s['prenom'] . ' ' . $s['nom'], 'Stagiaire · ' . $s['filiere_nom']);
                }
            }
        }

        foreach (Message::resumeParInterlocuteur($u) as $cle => $resume) {
            if (isset($contacts[$cle])) {
                $contacts[$cle]['nonLus'] = $resume['nonLus'];
                $contacts[$cle]['dernier'] = $resume['dernier'];
            }
        }
        $liste = array_values($contacts);
        usort($liste, fn($a, $b) => strcmp($b['dernier']['envoyeLe'] ?? '', $a['dernier']['envoyeLe'] ?? '') ?: strcmp($a['nom'], $b['nom']));
        return $this->ok($liste);
    }

    public function nonLus(Request $r): Response
    {
        return $this->ok(['nonLus' => Message::nonLus($r->utilisateur())]);
    }

    private function interlocuteur(array $source): array
    {
        $d = $this->valider($source, [
            'role' => 'required|in:admin,encadreur,stagiaire',
            'id' => 'required|id',
        ], ['role' => 'Destinataire', 'id' => 'Destinataire']);
        return [$d['role'], $d['id']];
    }

    /** GET /messages?role=encadreur&id=3 — conversation (les messages reçus sont marqués lus). */
    public function conversation(Request $r): Response
    {
        $u = $r->utilisateur();
        [$role, $id] = $this->interlocuteur(['role' => $r->query('role'), 'id' => $r->query('id')]);
        if (!$this->acces()->peutCommuniquer($u, $role, $id)) {
            throw HttpException::forbidden("Vous n'êtes pas autorisé à échanger avec cet utilisateur.");
        }
        Message::marquerLus($u, $role, $id);
        return $this->ok(Message::conversation($u, $role, $id));
    }

    /** POST /messages (JSON ou multipart) : destinataireRole, destinataireId, contenu, pieceJointe? */
    public function store(Request $r): Response
    {
        FileService::verifierTailleRequete();
        $u = $r->utilisateur();
        [$role, $id] = $this->interlocuteur(['role' => $r->input('destinataireRole'), 'id' => $r->input('destinataireId')]);
        if (!$this->acces()->peutCommuniquer($u, $role, $id)) {
            throw HttpException::forbidden("Vous n'êtes pas autorisé à écrire à cet utilisateur.");
        }
        $d = $this->valider($r->corps(), ['contenu' => 'nullable|string|max:5000'], ['contenu' => 'Message']);
        $piece = $r->fichier('pieceJointe');
        if (empty($d['contenu']) && $piece === null) {
            throw HttpException::unprocessable('Le message est vide.', ['contenu' => 'Saisissez un message ou joignez un fichier.']);
        }

        $fs = new FileService();
        $fichier = $piece !== null ? $fs->enregistrer($piece, 'msg', $u['id'], self::EXTENSIONS, 10) : null;
        $stmt = Database::connexion()->prepare('SELECT COUNT(*) FROM messages WHERE expediteur_role = ? AND expediteur_id = ? AND destinataire_role = ? AND destinataire_id = ? AND lu_le IS NULL');
        $stmt->execute([$u['role'], $u['id'], $role, $id]);
        $dejaNonLus = (int)$stmt->fetchColumn();
        try {
            $mid = Message::inserer([
                'expediteur_role' => $u['role'], 'expediteur_id' => $u['id'],
                'destinataire_role' => $role, 'destinataire_id' => $id,
                'contenu' => $d['contenu'] ?? '',
                'piece_jointe' => $fichier['chemin'] ?? null,
                'piece_jointe_nom' => $fichier['nomOriginal'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $fs->supprimer($fichier['chemin'] ?? null);
            throw $e;
        }
        // Une seule notification tant que les messages précédents n'ont pas été lus
        if ($dejaNonLus === 0) {
            $nom = $u['role'] === 'admin' ? 'Administration' : $u['nom'];
            $lien = match ($role) {
                'encadreur' => '/encadreur/messages',
                'stagiaire' => '/stagiaire/messages',
                default => '/messages',
            };
            (new NotificationService())->notifier($role, $id, 'message', "Nouveau message de $nom", mb_substr((string)($d['contenu'] ?? 'Pièce jointe'), 0, 120), $lien);
        }
        return $this->cree(Message::versApi(Message::trouver($mid), $u));
    }

    /** GET /messages/{id}/piece-jointe — réservé à l'expéditeur et au destinataire. */
    public function pieceJointe(Request $r): Response
    {
        $u = $r->utilisateur();
        $m = Message::trouver($r->paramId());
        $participant = $m !== null && (
            ($m['expediteur_role'] === $u['role'] && (int)$m['expediteur_id'] === $u['id'])
            || ($m['destinataire_role'] === $u['role'] && (int)$m['destinataire_id'] === $u['id'])
        );
        if (!$participant || $m['piece_jointe'] === null) {
            throw HttpException::notFound('Pièce jointe introuvable.');
        }
        return (new FileService())->reponse($m['piece_jointe'], (string)($m['piece_jointe_nom'] ?? 'piece-jointe'), $r->query('telecharger') !== '1');
    }
}
