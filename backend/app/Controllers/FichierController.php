<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Stagiaire;
use App\Services\FileService;
use App\Services\Journal;

/** CV et dernières versions des livrables d'un stagiaire (accès contrôlé par le middleware). */
final class FichierController extends Controller
{
    private const COLONNES = ['cv' => 'cv', 'rapport' => 'rapport', 'projet' => 'projet_zip'];

    /** POST /stagiaires/{id}/cv (multipart, champ « cv ») — stagiaire lui-même ou administrateur. */
    public function deposerCv(Request $r): Response
    {
        FileService::verifierTailleRequete();
        $id = $r->paramId();
        $s = Stagiaire::trouver($id);
        $fs = new FileService();
        $fichier = $fs->enregistrer($r->fichier('cv'), 'cv', $id, ['pdf', 'docx', 'doc'], 5);
        Stagiaire::modifier($id, ['cv' => $fichier['chemin']]);
        if (!empty($s['cv']) && $s['cv'] !== $fichier['chemin']) {
            $fs->supprimer($s['cv']); // l'ancien CV n'est supprimé qu'une fois le nouveau enregistré
        }
        Journal::enregistrer($r->utilisateur(), 'cv_depose', 'Nouveau CV déposé', 'stagiaire', $id, $id);
        return $this->ok(['cv' => $fichier['chemin']], 'CV enregistré.');
    }

    /** GET /stagiaires/{id}/fichiers/{cv|rapport|projet}[?telecharger=1] */
    public function telecharger(Request $r): Response
    {
        $type = (string)$r->param('type');
        if (!isset(self::COLONNES[$type])) {
            throw HttpException::badRequest('Type de fichier invalide.');
        }
        $id = $r->paramId();
        $s = Stagiaire::trouver($id);
        $chemin = $s[self::COLONNES[$type]] ?? null;
        Journal::enregistrer($r->utilisateur(), 'telechargement', "Téléchargement : $type du stagiaire #$id", 'stagiaire', $id, null, true);
        return (new FileService())->reponse($chemin, $type . '_' . ($s['prenom'] ?? '') . '_' . ($s['nom'] ?? ''), $r->query('telecharger') !== '1');
    }
}
