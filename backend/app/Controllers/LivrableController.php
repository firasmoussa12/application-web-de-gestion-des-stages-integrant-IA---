<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Affectation;
use App\Models\Livrable;
use App\Models\Stagiaire;
use App\Services\FileService;
use App\Services\Journal;
use App\Services\NotificationService;

/**
 * Livrables versionnés (rapport PDF/DOC/DOCX, projet ZIP).
 * Chaque dépôt crée une nouvelle version : les versions précédentes et leurs
 * fichiers sont conservés (historique). stagiaires.rapport / projet_zip pointent
 * toujours vers la dernière version (compatibilité avec l'existant).
 */
final class LivrableController extends Controller
{
    private const TYPES = [
        'rapport' => ['colonne' => 'rapport', 'ext' => ['pdf', 'doc', 'docx'], 'max' => 10, 'libelle' => 'Rapport de stage'],
        'projet' => ['colonne' => 'projet_zip', 'ext' => ['zip'], 'max' => 40, 'libelle' => 'Projet (ZIP)'],
    ];
    private const DECISIONS_FR = ['valide' => 'validé', 'refuse' => 'refusé', 'modifications_demandees' => 'à modifier'];

    public function index(Request $r): Response
    {
        return $this->ok(Livrable::deStagiaire($r->paramId()));
    }

    public function mesLivrables(Request $r): Response
    {
        return $this->ok(Livrable::deStagiaires(Affectation::stagiairesActifsIds($r->utilisateur()['id'])));
    }

    public function tous(Request $r): Response
    {
        return $this->ok(Livrable::tousAvecStagiaire());
    }

    /** POST /livrables (multipart) : type, fichier, commentaire? — dépôt d'une nouvelle version. */
    public function store(Request $r): Response
    {
        FileService::verifierTailleRequete();
        $u = $r->utilisateur();
        $sid = $u['id'];
        $d = $this->valider($r->corps(), [
            'type' => 'required|in:rapport,projet',
            'commentaire' => 'nullable|string|max:2000',
        ], ['type' => 'Type de livrable', 'commentaire' => 'Commentaire']);
        $c = self::TYPES[$d['type']];

        $fs = new FileService();
        $fichier = $fs->enregistrer($r->fichier('fichier'), $d['type'], $sid, $c['ext'], $c['max']);
        try {
            $id = Database::transaction(function () use ($sid, $d, $c, $fichier) {
                $version = Livrable::prochaineVersion($sid, $d['type']);
                $id = Livrable::inserer([
                    'stagiaire_id' => $sid, 'type' => $d['type'], 'version' => $version, 'fichier' => $fichier['chemin'],
                    'nom_original' => $fichier['nomOriginal'], 'taille' => $fichier['taille'], 'commentaire' => $d['commentaire'] ?? null,
                ]);
                Stagiaire::modifier($sid, [$c['colonne'] => $fichier['chemin']]);
                return $id;
            });
        } catch (\Throwable $e) {
            $fs->supprimer($fichier['chemin']);
            throw $e;
        }
        $l = Livrable::trouver($id);
        Journal::enregistrer($u, 'livrable_depose', "{$c['libelle']} déposé (version {$l['version']})", 'livrable', $id, $sid);
        (new NotificationService())->notifierEncadreursDe($sid, 'livrable', 'Nouveau livrable à examiner', Stagiaire::nomComplet($sid) . " : {$c['libelle']} v{$l['version']}", '/encadreur/stagiaires/' . $sid);
        return $this->cree(Livrable::versApi($l), "{$c['libelle']} déposé (version {$l['version']}).");
    }

    /** PATCH /livrables/{id}/validation { decision: valide|refuse|modifications_demandees, justification?, observations? } */
    public function validation(Request $r): Response
    {
        $u = $r->utilisateur();
        $l = Livrable::trouver($r->paramId());
        if ($l === null) {
            throw HttpException::notFound('Livrable introuvable.');
        }
        $sid = (int)$l['stagiaire_id'];
        $this->acces()->exigerEncadreurDe($u, $sid);
        $d = $this->valider($r->corps(), [
            'decision' => 'required|in:valide,refuse,modifications_demandees',
            'justification' => 'nullable|string|max:3000',
            'observations' => 'nullable|string|max:5000',
        ], ['decision' => 'Décision', 'justification' => 'Justification', 'observations' => 'Observations']);
        if ($d['decision'] !== 'valide' && empty($d['justification'])) {
            throw HttpException::unprocessable('Une justification est obligatoire pour un refus ou une demande de modifications.', ['justification' => 'Obligatoire.']);
        }
        Livrable::modifier((int)$l['id'], [
            'statut' => $d['decision'],
            'justification' => $d['justification'] ?? null,
            'observations' => $d['observations'] ?? null,
            'traite_par' => $u['id'],
            'traite_le' => date('Y-m-d H:i:s'),
        ]);
        $libelle = self::TYPES[$l['type']]['libelle'] . ' v' . $l['version'];
        $etat = self::DECISIONS_FR[$d['decision']];
        Journal::enregistrer($u, 'livrable_' . $d['decision'], "$libelle $etat", 'livrable', (int)$l['id'], $sid);
        (new NotificationService())->notifierStagiaire($sid, 'livrable', ucfirst($libelle) . " : $etat", $d['justification'] ?? $d['observations'] ?? null, '/stagiaire/livrables');
        return $this->ok(Livrable::deStagiaire($sid), "Livrable $etat.");
    }

    /** GET /livrables/{id}/fichier — téléchargement après vérification des droits. */
    public function telecharger(Request $r): Response
    {
        $l = Livrable::trouver($r->paramId());
        if ($l === null) {
            throw HttpException::notFound('Livrable introuvable.');
        }
        $this->exigerAccesStagiaire($r, (int)$l['stagiaire_id']);
        $nom = $l['type'] . '_v' . $l['version'] . '_' . Stagiaire::nomComplet((int)$l['stagiaire_id']);
        Journal::enregistrer($r->utilisateur(), 'telechargement', "Téléchargement du livrable #{$l['id']}", 'livrable', (int)$l['id'], null, true);
        return (new FileService())->reponse($l['fichier'], $nom, $r->query('telecharger') !== '1');
    }
}
