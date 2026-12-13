<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Filiere;
use App\Services\Journal;

final class FiliereController extends Controller
{
    private const REGLES = ['nom' => 'required|string|max:150', 'niveau' => 'required|string|max:50'];
    private const LIBELLES = ['nom' => 'Nom de la filière', 'niveau' => 'Niveau'];

    /** Public : nécessaire au formulaire d'inscription. */
    public function index(Request $r): Response
    {
        return $this->ok(Filiere::liste());
    }

    public function store(Request $r): Response
    {
        $d = $this->valider($r->corps(), self::REGLES, self::LIBELLES);
        if (Filiere::doublon($d['nom'], $d['niveau'])) {
            throw HttpException::conflict('Cette filière existe déjà pour ce niveau.');
        }
        $id = Filiere::inserer($d);
        Journal::enregistrer($r->utilisateur(), 'filiere_creee', "Filière « {$d['nom']} » créée", 'filiere', $id);
        return $this->cree(['id' => $id] + $d, 'Filière ajoutée.');
    }

    public function update(Request $r): Response
    {
        $id = $r->paramId();
        if (!Filiere::existe($id)) {
            throw HttpException::notFound('Filière introuvable.');
        }
        $d = $this->valider($r->corps(), self::REGLES, self::LIBELLES);
        if (Filiere::doublon($d['nom'], $d['niveau'], $id)) {
            throw HttpException::conflict('Cette filière existe déjà pour ce niveau.');
        }
        Filiere::modifier($id, $d);
        return $this->ok(['id' => $id] + $d, 'Filière modifiée.');
    }

    /** Refusée si des stagiaires y sont inscrits (la cascade supprimerait leurs comptes). */
    public function destroy(Request $r): Response
    {
        $id = $r->paramId();
        if (!Filiere::existe($id)) {
            throw HttpException::notFound('Filière introuvable.');
        }
        $nb = Filiere::nbStagiaires($id);
        if ($nb > 0) {
            throw HttpException::conflict("Impossible de supprimer cette filière : $nb stagiaire(s) y sont inscrits. Changez d'abord leur filière ou supprimez-les.");
        }
        Filiere::supprimer($id);
        Journal::enregistrer($r->utilisateur(), 'filiere_supprimee', "Filière #$id supprimée", 'filiere', $id, null, true);
        return $this->ok(null, 'Filière supprimée.');
    }
}
