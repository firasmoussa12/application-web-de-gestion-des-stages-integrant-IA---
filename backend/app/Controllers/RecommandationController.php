<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Encadreur;
use App\Models\Sujet;
use App\Services\AnalyseException;
use App\Services\GeminiException;
use App\Services\Journal;
use App\Services\MlException;
use App\Services\MlService;
use App\Services\RateLimiter;
use App\Services\RecommandationService;

/**
 * Analyse des CV et recommandation des sujets par la couche IA hybride :
 * Google Gemini (extraction et explications, appelé uniquement depuis le serveur PHP)
 * + réseau de neurones TensorFlow / Keras (microservice mlservice, score). Aucun résultat n'est inventé :
 * tout provient des analyses réellement enregistrées (cv_analyses /
 * recommandations_sujets) ; si Gemini est indisponible, une erreur est renvoyée.
 */
final class RecommandationController extends Controller
{
    /** L'encadreur ne consulte les analyses que si l'administrateur l'y autorise. */
    private function exigerPermissionAnalyses(array $u): void
    {
        if ($u['role'] === 'encadreur' && !Encadreur::permission($u['id'], 'peut_voir_analyses')) {
            throw HttpException::forbidden("L'administrateur n'a pas autorisé la consultation des analyses de CV.");
        }
    }

    public function show(Request $r): Response
    {
        $this->exigerPermissionAnalyses($r->utilisateur());
        return $this->ok((new RecommandationService())->derniereAnalyse($r->paramId()));
    }

    public function analyser(Request $r): Response
    {
        $u = $r->utilisateur();
        $sid = $r->paramId();
        (new RateLimiter())->limiterOuRefuser(
            'analyse_cv',
            RateLimiter::cle('u', $u['role'], (string)$u['id']),
            max(1, (int)Config::get('gemini.max_analyses_par_heure', 20)),
            3600,
            "Nombre maximal d'analyses par heure atteint. Réessayez plus tard."
        );
        @set_time_limit(max(120, (int)Config::get('gemini.timeout', 60) * 6 + (int)Config::get('ml.timeout', 15) + 30));
        try {
            $resultat = (new RecommandationService())->analyser($sid, $u['role'], (bool)$r->input('forcer', false));
        } catch (AnalyseException | GeminiException | MlException $e) {
            throw new HttpException($e->statutHttp, $e->getMessage());
        }
        Journal::enregistrer($u, 'analyse_cv', 'Analyse du CV (Gemini + réseau de neurones)', 'stagiaire', $sid, $sid);
        return $this->ok($resultat);
    }

    /** Vue administrateur : dernière analyse de chaque stagiaire + indicateurs + état de Gemini et du service de Deep Learning. */
    public function index(Request $r): Response
    {
        $service = new RecommandationService();
        $pdo = Database::connexion();
        $stats = $pdo->query(
            'SELECT COUNT(*) AS total, COUNT(DISTINCT stagiaire_id) AS stagiaires, SUM(created_at > (NOW() - INTERVAL 7 DAY)) AS semaine FROM cv_analyses'
        )->fetch();
        $moyenne = $pdo->query('SELECT ROUND(AVG(score)) FROM recommandations_sujets WHERE rang = 1')->fetchColumn();

        // État de la configuration Gemini (aucun appel à l'API Gemini ici : pas de consommation de quota)
        // et du microservice de Deep Learning (simple GET /health, sans donnée personnelle)
        $cle = trim((string)Config::get('gemini.api_key', '')) !== '';
        try {
            $etatMl = MlService::depuisConfiguration()->etat();
        } catch (MlException) {
            $etatMl = null;
        }
        $modeleMl = is_array($etatMl) ? ($etatMl['modele'] ?? []) : [];
        $configuration = [
            'moteur' => 'gemini',
            'serviceDisponible' => $cle && $etatMl !== null,
            'modeleEntraine' => $etatMl !== null,
            'modele' => (string)Config::get('gemini.model', ''),
            'version' => $modeleMl['architecture'] ?? null,
            'dateEntrainement' => $modeleMl['date_entrainement'] ?? null,
            'evaluation' => is_array($etatMl) ? ($etatMl['metriques'] ?? null) : null,
            'classes' => [],
            'seuilConfiance' => null,
            'quotaParHeure' => (int)Config::get('gemini.max_analyses_par_heure', 20),
            'gemini' => $cle,
            'serviceML' => $etatMl !== null,
            'message' => match (true) {
                !$cle => "Clé GEMINI_API_KEY absente de backend/.env : les analyses de CV sont désactivées.",
                $etatMl === null => "Service de Deep Learning injoignable : lancez « python app.py » dans le dossier mlservice (ML_SERVICE_URL).",
                default => 'IA hybride opérationnelle : Gemini (modèle ' . Config::get('gemini.model') . ') + réseau de neurones TensorFlow / Keras.',
            },
        ];
        return $this->ok([
            'analyses' => $service->listeAnalyses(),
            'statistiques' => [
                'totalAnalyses' => (int)($stats['total'] ?? 0),
                'stagiairesAnalyses' => (int)($stats['stagiaires'] ?? 0),
                'analysesSemaine' => (int)($stats['semaine'] ?? 0),
                'scoreMoyenTop' => $moyenne !== null && $moyenne !== false ? (int)$moyenne : null,
            ],
            'configuration' => $configuration,
        ]);
    }

    /**
     * GET /stagiaires/{id}/competences — compétences communes et à développer
     * par rapport au sujet attribué, à partir de la DERNIÈRE analyse réelle :
     *  1. si le sujet figure dans les recommandations calculées par Gemini,
     *     on reprend exactement ses compétences communes / manquantes ;
     *  2. sinon, si le sujet déclare des compétences requises, comparaison
     *     déterministe (insensible à la casse et aux accents) avec les compétences
     *     extraites du CV ;
     *  3. sinon : aucune donnée (rien n'est inventé).
     */
    public function competences(Request $r): Response
    {
        $u = $r->utilisateur();
        $this->exigerPermissionAnalyses($u);
        $sid = $r->paramId();
        $analyse = (new RecommandationService())->derniereAnalyse($sid);
        $sujets = Sujet::deStagiaire($sid);
        $sujet = $sujets[0] ?? null;

        $resultat = [
            'analyseDisponible' => $analyse !== null,
            'analyse' => $analyse === null ? null : [
                'date' => $analyse['date'],
                'moteur' => $analyse['moteur'],
                'statut' => $analyse['statut'],
                'cnn' => $analyse['cnn'],
                'competencesExtraites' => $analyse['competencesExtraites'],
                'domainesCompetences' => $analyse['domainesCompetences'],
                'cvModifieDepuis' => $analyse['cvModifieDepuis'],
                'competencesHistoriques' => $analyse['competences'],
            ],
            'sujet' => $sujet ? ['id' => (int)$sujet['id'], 'titre' => $sujet['titre'], 'competencesRequises' => Sujet::listeCompetences($sujet['competences_requises'] ?? null)] : null,
            'comparaison' => null,
        ];
        if ($analyse === null || $sujet === null) {
            return $this->ok($resultat);
        }

        foreach ($analyse['recommandations'] as $reco) {
            if ($reco['sujetId'] === (int)$sujet['id']) {
                $resultat['comparaison'] = [
                    'source' => $analyse['moteur'] === 'cnn' ? 'recommandation_cnn' : 'recommandation_gemini',
                    'score' => $reco['score'],
                    'communes' => $reco['competencesCommunes'],
                    'aDevelopper' => $reco['competencesManquantes'],
                    'exigences' => $reco['exigences'],
                ];
                return $this->ok($resultat);
            }
        }

        $requises = Sujet::listeCompetences($sujet['competences_requises'] ?? null);
        $extraites = array_map(fn($c) => is_array($c) ? (string)$c['nom'] : (string)$c, $analyse['competencesExtraites'] ?: array_map(fn($c) => $c['nom'], $analyse['competences']));
        if ($requises !== [] && $extraites !== []) {
            $index = [];
            foreach ($extraites as $c) {
                $index[self::cle($c)] = true;
            }
            $communes = array_values(array_filter($requises, fn($c) => isset($index[self::cle($c)])));
            $resultat['comparaison'] = [
                'source' => 'comparaison_competences_sujet',
                'score' => null,
                'communes' => $communes,
                'aDevelopper' => array_values(array_diff($requises, $communes)),
                'exigences' => $requises,
            ];
        }
        return $this->ok($resultat);
    }

    private static function cle(string $c): string
    {
        $t = mb_strtolower(trim($c));
        if (class_exists('Normalizer')) {
            $t = preg_replace('/\p{Mn}+/u', '', (string)\Normalizer::normalize($t, \Normalizer::FORM_D)) ?? $t;
        }
        return preg_replace('/[^a-z0-9+#]/', '', $t) ?? $t;
    }
}
