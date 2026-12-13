<?php

// ============================================================
//  Routes de l'API REST (préfixe /api)
//
//  Middlewares :
//   auth            session valide + compte toujours actif
//   csrf            jeton X-CSRF-Token sur les écritures
//   role:a,b        contrôle d'accès basé sur les rôles (RBAC)
//   acces.stagiaire droits sur le stagiaire {id} (anti-IDOR)
//   limite:b,n,s    limitation du nombre de requêtes
// ============================================================

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AffectationController;
use App\Controllers\AuthController;
use App\Controllers\CompteController;
use App\Controllers\DashboardController;
use App\Controllers\EncadreurController;
use App\Controllers\EvaluationController;
use App\Controllers\FichierController;
use App\Controllers\FiliereController;
use App\Controllers\LivrableController;
use App\Controllers\MessageController;
use App\Controllers\NotificationController;
use App\Controllers\RecommandationController;
use App\Controllers\ReunionController;
use App\Controllers\StagiaireController;
use App\Controllers\SujetController;
use App\Controllers\TacheController;
use App\Core\Router;

return static function (Router $r): void {

    // ---------------------------------------------------------------- Public
    $r->post('/auth/login', [AuthController::class, 'login']);
    $r->get('/auth/me', [AuthController::class, 'me']);
    $r->post('/auth/logout', [AuthController::class, 'logout']);
    $r->get('/auth/questions', [AuthController::class, 'questions']);
    $r->post('/auth/recuperation/question', [AuthController::class, 'questionRecuperation'], ['limite:recup_question,30,900']);
    $r->post('/auth/recuperation/verifier', [AuthController::class, 'verifierReponse']);
    $r->post('/auth/reinitialisation', [AuthController::class, 'reinitialiser'], ['limite:reset_confirm,10,900']);
    $r->get('/auth/activation/{token:slug}', [AuthController::class, 'infosActivation'], ['limite:activation,30,900']);
    $r->post('/auth/activation', [AuthController::class, 'activer'], ['limite:activation,10,900']);

    $r->get('/filieres', [FiliereController::class, 'index']);
    $r->post('/inscription', [StagiaireController::class, 'inscription'], ['limite:inscription,5,3600']);

    // ------------------------------------------------------- Utilisateurs connectés
    $r->groupe('', ['auth', 'csrf'], static function (Router $r): void {

        // Mon compte (3 rôles)
        $r->get('/compte', [CompteController::class, 'show']);
        $r->put('/compte/mot-de-passe', [CompteController::class, 'motDePasse'], ['limite:compte,10,900']);
        $r->put('/compte/question', [CompteController::class, 'question'], ['limite:compte,10,900']);
        $r->put('/compte/profil', [CompteController::class, 'profil'], ['role:encadreur,stagiaire']);

        // Tableaux de bord
        $r->get('/admin/dashboard', [DashboardController::class, 'admin'], ['role:admin']);
        $r->get('/stagiaire/dashboard', [DashboardController::class, 'stagiaire'], ['role:stagiaire']);
        $r->get('/encadreur/dashboard', [DashboardController::class, 'encadreur'], ['role:encadreur']);

        // Espace encadreur
        $r->get('/encadreur/stagiaires', [EncadreurController::class, 'mesStagiaires'], ['role:encadreur']);
        $r->get('/encadreur/stagiaires/{id}', [EncadreurController::class, 'monStagiaire'], ['role:encadreur', 'acces.stagiaire']);
        $r->get('/encadreur/sujets', [SujetController::class, 'index'], ['role:encadreur']);
        $r->get('/encadreur/taches', [TacheController::class, 'mesTaches'], ['role:encadreur']);
        $r->get('/encadreur/livrables', [LivrableController::class, 'mesLivrables'], ['role:encadreur']);
        $r->get('/encadreur/evaluations', [EvaluationController::class, 'index'], ['role:encadreur']);

        // Filières (admin)
        $r->post('/filieres', [FiliereController::class, 'store'], ['role:admin']);
        $r->put('/filieres/{id}', [FiliereController::class, 'update'], ['role:admin']);
        $r->delete('/filieres/{id}', [FiliereController::class, 'destroy'], ['role:admin']);

        // Stagiaires
        $r->get('/stagiaires', [StagiaireController::class, 'index']);
        $r->post('/stagiaires', [StagiaireController::class, 'store'], ['role:admin']);
        $r->get('/stagiaires/{id}', [StagiaireController::class, 'show'], ['acces.stagiaire']);
        $r->put('/stagiaires/{id}', [StagiaireController::class, 'update'], ['role:admin']);
        $r->patch('/stagiaires/{id}/statut', [StagiaireController::class, 'statut'], ['role:admin']);
        $r->patch('/stagiaires/{id}/stage', [StagiaireController::class, 'stage'], ['role:admin']);
        $r->delete('/stagiaires/{id}', [StagiaireController::class, 'destroy'], ['role:admin']);
        $r->post('/stagiaires/{id}/cv', [FichierController::class, 'deposerCv'], ['role:admin,stagiaire', 'acces.stagiaire', 'limite:upload,20,3600']);
        $r->get('/stagiaires/{id}/fichiers/{type:slug}', [FichierController::class, 'telecharger'], ['acces.stagiaire']);
        $r->get('/stagiaires/{id}/activites', [StagiaireController::class, 'activites'], ['acces.stagiaire']);
        $r->get('/stagiaires/{id}/progression', [StagiaireController::class, 'progression'], ['acces.stagiaire']);

        // Encadreurs (comptes gérés par l'administrateur)
        $r->get('/encadreurs', [EncadreurController::class, 'index']);
        $r->post('/encadreurs', [EncadreurController::class, 'store'], ['role:admin']);
        $r->get('/encadreurs/{id}', [EncadreurController::class, 'show'], ['role:admin']);
        $r->put('/encadreurs/{id}', [EncadreurController::class, 'update'], ['role:admin']);
        $r->patch('/encadreurs/{id}/activation', [EncadreurController::class, 'activation'], ['role:admin']);
        $r->patch('/encadreurs/{id}/permissions', [EncadreurController::class, 'permissions'], ['role:admin']);
        $r->post('/encadreurs/{id}/lien-activation', [EncadreurController::class, 'lienActivation'], ['role:admin']);
        $r->delete('/encadreurs/{id}', [EncadreurController::class, 'destroy'], ['role:admin']);

        // Affectations
        $r->get('/affectations', [AffectationController::class, 'index'], ['role:admin']);
        $r->post('/affectations', [AffectationController::class, 'store'], ['role:admin']);
        $r->post('/affectations/reaffectation', [AffectationController::class, 'reaffecter'], ['role:admin']);
        $r->delete('/affectations/{id}', [AffectationController::class, 'destroy'], ['role:admin']);

        // Sujets
        $r->get('/sujets', [SujetController::class, 'index']);
        $r->post('/sujets', [SujetController::class, 'store'], ['role:admin,encadreur']);
        $r->get('/sujets/{id}', [SujetController::class, 'show']);
        $r->put('/sujets/{id}', [SujetController::class, 'update'], ['role:admin,encadreur']);
        $r->delete('/sujets/{id}', [SujetController::class, 'destroy'], ['role:admin,encadreur']);
        $r->patch('/sujets/{id}/validation', [SujetController::class, 'validation'], ['role:admin']);
        $r->patch('/sujets/{id}/attribution', [SujetController::class, 'attribution'], ['role:admin']);
        $r->put('/sujets/{id}/etapes', [SujetController::class, 'etapes'], ['role:admin,encadreur']);
        $r->patch('/sujets/{id}/pedagogie', [SujetController::class, 'pedagogie'], ['role:admin,encadreur']);

        // Tâches
        $r->get('/stagiaires/{id}/taches', [TacheController::class, 'index'], ['acces.stagiaire']);
        $r->post('/stagiaires/{id}/taches', [TacheController::class, 'store'], ['role:encadreur', 'acces.stagiaire']);
        $r->get('/taches/{id}', [TacheController::class, 'show']);
        $r->patch('/taches/{id}', [TacheController::class, 'update'], ['role:encadreur,stagiaire']);
        $r->delete('/taches/{id}', [TacheController::class, 'destroy'], ['role:encadreur']);
        $r->post('/taches/{id}/soumission', [TacheController::class, 'soumettre'], ['role:stagiaire']);
        $r->post('/taches/{id}/validation', [TacheController::class, 'validation'], ['role:encadreur']);
        $r->get('/taches/{id}/commentaires', [TacheController::class, 'commentaires']);
        $r->post('/taches/{id}/commentaires', [TacheController::class, 'commenter'], ['limite:commentaire,60,600']);

        // Livrables (versions)
        $r->get('/stagiaires/{id}/livrables', [LivrableController::class, 'index'], ['acces.stagiaire']);
        $r->post('/livrables', [LivrableController::class, 'store'], ['role:stagiaire', 'limite:upload,20,3600']);
        $r->patch('/livrables/{id}/validation', [LivrableController::class, 'validation'], ['role:encadreur']);
        $r->get('/livrables/{id}/fichier', [LivrableController::class, 'telecharger']);
        $r->get('/livrables', [LivrableController::class, 'tous'], ['role:admin']);

        // Évaluations
        $r->get('/stagiaires/{id}/evaluations', [EvaluationController::class, 'parStagiaire'], ['acces.stagiaire']);
        $r->post('/stagiaires/{id}/evaluations', [EvaluationController::class, 'store'], ['role:encadreur', 'acces.stagiaire']);
        $r->put('/evaluations/{id}', [EvaluationController::class, 'update'], ['role:encadreur']);
        $r->patch('/evaluations/{id}/publication', [EvaluationController::class, 'publication'], ['role:encadreur']);
        $r->delete('/evaluations/{id}', [EvaluationController::class, 'destroy'], ['role:encadreur']);
        $r->get('/evaluations/{id}/pdf', [EvaluationController::class, 'pdf']);
        $r->get('/evaluations', [EvaluationController::class, 'index'], ['role:admin']);

        // Messagerie
        $r->get('/messages/contacts', [MessageController::class, 'contacts']);
        $r->get('/messages/non-lus', [MessageController::class, 'nonLus']);
        $r->get('/messages', [MessageController::class, 'conversation']);
        $r->post('/messages', [MessageController::class, 'store'], ['limite:message,60,600']);
        $r->get('/messages/{id}/piece-jointe', [MessageController::class, 'pieceJointe']);

        // Réunions
        $r->get('/reunions', [ReunionController::class, 'index']);
        $r->post('/reunions', [ReunionController::class, 'store'], ['role:encadreur']);
        $r->put('/reunions/{id}', [ReunionController::class, 'update'], ['role:encadreur']);
        $r->patch('/reunions/{id}/annulation', [ReunionController::class, 'annuler'], ['role:encadreur']);
        $r->patch('/reunions/{id}/compte-rendu', [ReunionController::class, 'compteRendu'], ['role:encadreur']);

        // Notifications
        $r->get('/notifications', [NotificationController::class, 'index']);
        $r->patch('/notifications/lecture', [NotificationController::class, 'toutLire']);
        $r->patch('/notifications/{id}/lecture', [NotificationController::class, 'lire']);

        // Analyse des CV (CNN) et recommandation des sujets
        $r->get('/stagiaires/{id}/analyse', [RecommandationController::class, 'show'], ['acces.stagiaire']);
        $r->post('/stagiaires/{id}/analyse', [RecommandationController::class, 'analyser'], ['role:admin,stagiaire', 'acces.stagiaire']);
        $r->get('/stagiaires/{id}/competences', [RecommandationController::class, 'competences'], ['role:encadreur,admin', 'acces.stagiaire']);
        $r->get('/analyses', [RecommandationController::class, 'index'], ['role:admin']);

        // Administration
        $r->get('/admin/journal', [AdminController::class, 'journal'], ['role:admin']);
        $r->get('/admin/supervision', [AdminController::class, 'supervision'], ['role:admin']);
        $r->get('/admin/charge-encadreurs', [AdminController::class, 'chargeEncadreurs'], ['role:admin']);
    });
};
