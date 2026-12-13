<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Models\Evaluation;
use App\Services\CvTextExtractor;
use App\Services\EvaluationService;
use App\Services\GeminiException;
use App\Services\GeminiService;
use App\Services\RecommandationService;
use App\Services\CompatibiliteService;
use App\Services\MlException;
use App\Services\MlService;
use App\Services\ProgressionService;
use App\Services\QuestionSecuriteService;
use App\Support\PdfDocument;
use App\Support\SqlSplitter;
use App\Validators\Validator;
use Tests\TestCase;

final class UnitTests
{
    public function __construct(private TestCase $t)
    {
    }

    public function executer(): void
    {
        $t = $this->t;

        $t->section('Unitaires : validation des entrées');
        $ok = Validator::valider(
            ['titre' => '  Rapport  ', 'note' => '15,5', 'date' => '2026-12-31', 'p' => 'haute', 'debut' => '2026-12-20T09:30'],
            ['titre' => 'required|string|max:200', 'note' => 'required|numeric|between:0,20', 'date' => 'nullable|date', 'p' => 'required|in:basse,haute', 'debut' => 'required|datetime']
        );
        $t->egal('Rapport', $ok['titre'], 'chaîne nettoyée (trim)');
        $t->egal(15.5, $ok['note'], 'nombre décimal avec virgule accepté');
        $t->egal('2026-12-20 09:30:00', $ok['debut'], 'date-heure ISO normalisée');
        $t->verifier($this->echoue(fn() => Validator::valider(['note' => 21], ['note' => 'required|numeric|between:0,20'])) === 422, 'note > 20 refusée (422)');
        $t->verifier($this->echoue(fn() => Validator::valider(['date' => '2026-02-30'], ['date' => 'required|date'])) === 422, 'date impossible refusée');
        $t->verifier($this->echoue(fn() => Validator::valider(['p' => 'x'], ['p' => 'required|in:a,b'])) === 422, 'valeur hors liste refusée');
        $t->verifier($this->echoue(fn() => Validator::valider([], ['t' => 'required|string'])) === 422, 'champ obligatoire manquant refusé');
        $t->verifier($this->echoue(fn() => Validator::valider(['u' => 'javascript:alert(1)'], ['u' => 'required|string|url'])) === 422, 'URL non http(s) refusée');
        $t->egal('Le mot de passe doit contenir au moins une lettre et un chiffre.', Validator::erreurMotDePasse('abcdefgh'), 'politique de mot de passe');
        $t->egal(null, Validator::erreurMotDePasse('Stage2026'), 'mot de passe conforme accepté');

        $t->section('Unitaires : calculs métier');
        $t->egal(['pourcentage' => 67, 'total' => 3, 'terminees' => 2, 'enRetard' => 1, 'aucuneTache' => false], ProgressionService::calculer(3, 2, 1), 'progression = tâches validées / tâches');
        $t->egal(0, ProgressionService::calculer(0, 0, 0)['pourcentage'], 'aucune tâche : 0 %');
        $t->egal(50, ProgressionService::moyenne([['pourcentage' => 40, 'aucuneTache' => false], ['pourcentage' => 60, 'aucuneTache' => false], ['pourcentage' => 0, 'aucuneTache' => true]]), 'moyenne ignorant les stages sans tâche');
        $notes = array_combine(array_keys(Evaluation::CRITERES), [12, 14, 16, 10, 18, 13, 15, 14]);
        $t->egal(14.0, EvaluationService::noteGlobale($notes), 'note globale = moyenne des 8 critères');
        $t->egal('qualiteTechnique', Evaluation::cleApi('qualite_technique'), 'clé API des critères (camelCase)');
        $t->egal('Bien', EvaluationService::mention(14.0), 'mention');
        $t->egal(QuestionSecuriteService::normaliser('  Élève  École '), 'eleve ecole', 'normalisation des réponses de sécurité');

        $t->section('Unitaires : IA hybride (anonymisation, validation, critères, explications)');
        $cv = "Rania Haddad\nrania.haddad@exemple.tn | +216 22 333 444 | linkedin.com/in/rania\nAdresse : 12 rue de la Liberté, Sfax\nNée le 14/05/2003 à Sfax\nCompétences : Python, SQL";
        $anonyme = CvTextExtractor::anonymiser($cv, 'Rania', 'Haddad');
        $t->verifier(!preg_match('/rania|haddad|333 444|liberté|14\/05\/2003|linkedin/i', $anonyme), 'anonymisation : nom, email, téléphone, adresse, naissance, lien masqués');
        $t->verifier(str_contains($anonyme, 'Python, SQL'), 'anonymisation : compétences conservées');
        $p = RecommandationService::validerProfil(['est_cv' => true, 'resume' => '<b>Dev</b>', 'niveau' => 'Expert', 'annees_experience' => 99,
            'competences' => [['nom' => 'Python', 'categorie' => 'langage', 'niveau' => 150, 'preuve' => 'x'], ['nom' => 'python', 'categorie' => 'langage', 'niveau' => 10, 'preuve' => 'x'], ['nom' => 'Go', 'categorie' => '???', 'niveau' => -5, 'preuve' => 'x'], 'texte'],
            'points_a_verifier' => []], 'Compétences : Python');
        $t->egal(['Python', 'Go'], array_column($p['competences'], 'nom'), 'profil : doublons et éléments invalides ignorés');
        $t->verifier($p['competences'][0]['niveau'] === 100 && $p['competences'][1]['niveau'] === 0 && $p['competences'][1]['categorie'] === 'autre', 'profil : niveaux bornés, catégorie inconnue → autre');
        $t->verifier($p['niveau'] === '' && $p['annees_experience'] === 40.0 && $p['resume'] === 'Dev', 'profil : énumérations, bornes et balises HTML contrôlées');
        $t->verifier($p['competences'][1]['trouvee_dans_cv'] === false && $p['statut'] === 'ok', 'profil : compétence non retrouvée dans le CV signalée');
        $t->egal('verification_requise', RecommandationService::validerProfil(['est_cv' => false, 'competences' => [['nom' => 'PHP']]], 'x')['statut'], 'document qui n\'est pas un CV : vérification requise, aucune compétence');
        // Critères d'entrée du réseau de neurones (calcul déterministe côté serveur)
        $profilTest = ['domaine_principal' => 'Data science', 'competences' => [['nom' => 'Python', 'niveau' => 80], ['nom' => 'SQL', 'niveau' => 40]],
            'experiences' => [['intitule' => 'Projet analyse de données', 'organisation' => 'Labo', 'description' => 'Modèles Python et tableaux SQL']],
            'formations' => [['diplome' => 'Licence informatique', 'etablissement' => 'Faculté']]];
        $cr = CompatibiliteService::criteres($profilTest, ['competences' => ['Python', 'SQL', 'Docker', 'Python'], 'experiences_attendues' => ['analyse de données'], 'formations_attendues' => ['informatique', 'statistique']], 'Génie informatique', true);
        $t->egal(0.5333, $cr['skills_match'], 'compétences : (0,9 + 0,7 + 0) / 3 ≈ 0,533 (doublon ignoré)');
        $t->egal(['Python', 'SQL'], $cr['communes'], 'compétences communes');
        $t->egal(['Docker'], $cr['manquantes'], 'compétences manquantes');
        $t->egal(0.7, $cr['experience_match'], 'expérience : 0,8 × 3/4 termes retrouvés + 0,2 × 1/2 expérience = 0,7');
        $t->egal(0.7, $cr['education_match'], 'formation : 0,6 × 1/2 domaines + 0,4 × filière = 0,7');
        $vide = CompatibiliteService::criteres(['competences' => [], 'experiences' => [], 'formations' => []], ['competences' => [], 'experiences_attendues' => [], 'formations_attendues' => []], 'X', false);
        $t->verifier($vide['skills_match'] === 0.0 && $vide['experience_match'] === 0.0 && $vide['education_match'] === 0.5, 'profil vide : critères nuls, sujet ouvert à toutes les filières → 0,5');
        $t->egal(70, CompatibiliteService::niveauDans([['nom' => 'Angular 17', 'niveau' => 70]], 'angular'), 'correspondance tolérante (« Angular » ⊂ « Angular 17 »)');
        $t->egal(null, CompatibiliteService::niveauDans([['nom' => 'C', 'niveau' => 70]], 'C#'), 'pas de faux positif sur les noms courts');

        // Exigences des sujets lues par Gemini : identifiants contrôlés, MySQL fait foi
        $candidats = [7 => ['id' => 7, 'titre' => 'A', 'competences_requises' => ['Python', 'Docker']], 9 => ['id' => 9, 'titre' => 'B', 'competences_requises' => []]];
        $sj = RecommandationService::validerSujets(['sujets' => [
            ['sujet_id' => 7, 'competences' => ['Rust'], 'experiences_attendues' => ['API REST'], 'formations_attendues' => ['informatique']],
            ['sujet_id' => 42, 'competences' => ['Go']],
            ['sujet_id' => '9', 'competences' => ['Java', '<b>Spring</b>'], 'experiences_attendues' => 'x'],
            ['sujet_id' => 9, 'competences' => ['Cobol']],
        ]], $candidats);
        $t->egal([7, 9], array_keys($sj), 'exigences : sujet inconnu et doublon rejetés');
        $t->egal(['Python', 'Docker'], $sj[7]['competences'], 'compétences déclarées dans MySQL prioritaires sur celles de Gemini');
        $t->verifier($sj[9]['competences'] === ['Java', 'Spring'] && $sj[9]['experiences_attendues'] === [], 'exigences lues par Gemini nettoyées quand le sujet n\'en déclare pas');

        // Explications : n'altèrent jamais les scores du modèle
        $res = ['recommandations' => [['sujet_id' => 7, 'titre' => 'A', 'score' => 81, 'raison' => '', 'competences_correspondantes' => ['Python'], 'competences_manquantes' => ['Docker'], 'exigences' => ['Python', 'Docker']]],
            'details' => ['7' => ['criteres' => ['competences' => 45, 'experience' => 70, 'formation' => 100]]], 'synthese' => '', 'methode' => [], 'explication' => 'aucune'];
        $ex = RecommandationService::appliquerExplications(['synthese' => 'S', 'explications' => [['sujet_id' => 7, 'justification' => 'Bon profil, score 100 %'], ['sujet_id' => 99, 'justification' => 'X']]], $res);
        $t->verifier($ex['recommandations'][0]['score'] === 81 && $ex['recommandations'][0]['raison'] === 'Bon profil, score 100 %' && count($ex['recommandations']) === 1, 'explication ajoutée, score du modèle inchangé, sujet inconnu ignoré');
        $fb = RecommandationService::appliquerExplications([], $res, 'indisponible');
        $t->verifier(str_contains($fb['recommandations'][0]['raison'], 'compétences 45 %') && $fb['explication'] === 'indisponible', 'sans Gemini : résumé factuel des critères, rien d\'inventé');

        // Client du service de Deep Learning : critères validés avant tout envoi
        $t->egal(500, $this->codeMl(fn() => MlService::depuisConfiguration()->predire([['skills_match' => 1.5, 'experience_match' => 0.2, 'education_match' => 0.3]])), 'critère hors de [0, 1] refusé avant l\'envoi au service ML');
        $t->egal(500, $this->codeMl(fn() => MlService::depuisConfiguration()->predire([['skills_match' => 0.5, 'experience_match' => '0.2', 'education_match' => 0.3]])), 'critère non numérique refusé');
        if (trim((string)\App\Core\Config::get('gemini.api_key', '')) === '') {
            $t->egal(503, $this->codeGemini(fn() => GeminiService::depuisConfiguration()), 'clé GEMINI_API_KEY absente : erreur 503 explicite');
        }

        $t->section('Unitaires : PDF, SQL, routeur');
        $pdf = new PdfDocument('Test é');
        $pdf->texte(40, 60, 'Évaluation : qualité « technique »', 12, true);
        $pdf->paragraphe(40, 80, 300, str_repeat('Texte long avec accents éàù. ', 40));
        $binaire = $pdf->generer();
        $t->verifier(str_starts_with($binaire, '%PDF-1.4') && str_ends_with(trim($binaire), '%%EOF'), 'document PDF valide (en-tête et fin)');
        $t->verifier($pdf->nbPages() >= 1 && preg_match('/\/Count \d+/', $binaire) === 1, 'arbre des pages PDF');
        $t->egal(3, count(SqlSplitter::decouper("CREATE TABLE a (x INT); -- commentaire ; ici\nINSERT INTO a VALUES (1);\nSELECT 'a;b';")), 'découpage SQL (chaînes et commentaires)');

        $router = new Router([]);
        $router->get('/stagiaires/{id}/fichiers/{type:slug}', [Controleur::class, 'action']);
        $req = new Request('GET', '/stagiaires/12/fichiers/cv');
        $rep = $router->dispatch($req);
        $t->egal(['id' => '12', 'type' => 'cv'], $rep->contenu()['data'] ?? null, 'routeur : paramètres extraits');
        $t->egal(405, $router->dispatch(new Request('POST', '/stagiaires/12/fichiers/cv'))->statut(), 'routeur : 405 méthode non autorisée');
        $t->egal(404, $router->dispatch(new Request('GET', '/stagiaires/abc/fichiers/cv'))->statut(), 'routeur : identifiant non numérique rejeté (404)');
        $t->egal(404, $router->dispatch(new Request('GET', '/stagiaires/1/fichiers/..%2F..%2Fetc'))->statut(), 'routeur : traversée de répertoire rejetée');
    }

    private function echoue(callable $fn): int
    {
        try {
            $fn();
            return 0;
        } catch (HttpException $e) {
            return $e->statut;
        }
    }

    private function codeMl(callable $f): int
    {
        try {
            $f();
        } catch (MlException $e) {
            return $e->statutHttp;
        }
        return 0;
    }

    private function codeGemini(callable $f): int
    {
        try {
            $f();
        } catch (GeminiException $e) {
            return $e->statutHttp;
        }
        return 0;
    }
}

final class Controleur
{
    public function action(Request $r): Response
    {
        return Response::json(['id' => $r->param('id'), 'type' => $r->param('type')]);
    }
}
