<?php

// ============================================================
//  RecommandationService — couche IA HYBRIDE :
//  Google Gemini (compréhension et explication) + réseau de neurones
//  MLP TensorFlow / Keras (score de compatibilité).
//
//  1. CV (PDF/DOCX) -> texte extrait SUR LE SERVEUR -> anonymisé
//     -> Gemini : profil structuré JSON (compétences, expériences,
//     formations…). Mis en cache par empreinte du CV + modèle.
//  2. Sujets APPROUVÉS et LIBRES de la filière (MySQL)
//     -> Gemini : exigences structurées JSON de chaque sujet
//     (compétences, expériences attendues, formations attendues).
//     Mis en cache par sujet (storage/cache/sujets-ia).
//  3. Le serveur calcule 3 critères normalisés entre 0 et 1
//     (CompatibiliteService) : compétences, expériences, formation.
//  4. Le microservice Python (mlservice) prédit le score avec le MLP
//     3 → 8 → 2 → 1 entraîné (model.keras). Les sujets sont classés
//     par score décroissant : les 5 meilleurs sont retenus.
//  5. Gemini explique ces recommandations SANS modifier les scores.
//  Gemini ne produit jamais le score. Si Gemini ou le service de Deep
//  Learning sont indisponibles, une erreur est renvoyée : aucun
//  résultat n'est jamais inventé. Les recommandations restent une aide
//  à la décision : l'attribution d'un sujet est faite par l'administrateur.
//  Les analyses historiques (ancien moteur, CNN, Gemini seul) restent lisibles.
// ============================================================

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Models\Sujet;
use PDO;
use Throwable;

final class RecommandationService
{
    public const NB_RECOMMANDATIONS = 5;
    /** Version des consignes : invalide le cache des profils si elle change. */
    public const VERSION_PROMPT = 1;
    /** Version des consignes d'extraction des sujets : invalide leur cache si elle change. */
    public const VERSION_SUJETS = 1;
    private const MAX_SUJETS_CANDIDATS = 30;
    private const CATEGORIES = ['langage', 'framework', 'base_de_donnees', 'outil', 'methode', 'reseau_systeme', 'data_ia', 'autre'];
    private const NIVEAUX = ['Débutant', 'Intermédiaire', 'Avancé'];

    private PDO $pdo;
    private FileService $fichiers;
    private ?GeminiService $gemini;
    private ?MlService $ml;

    public function __construct(?PDO $pdo = null, ?GeminiService $gemini = null, ?MlService $ml = null)
    {
        $this->pdo = $pdo ?? Database::connexion();
        $this->fichiers = new FileService();
        $this->gemini = $gemini;
        $this->ml = $ml;
    }

    private function gemini(): GeminiService
    {
        return $this->gemini ??= GeminiService::depuisConfiguration();
    }

    private function ml(): MlService
    {
        return $this->ml ??= MlService::depuisConfiguration();
    }

    // =========================================================
    // Analyse complète
    // =========================================================
    public function analyser(int $stagiaireId, string $demandePar, bool $forcerProfil = false): array
    {
        $stagiaire = $this->chargerStagiaire($stagiaireId);
        $chemin = $this->fichiers->resoudre($stagiaire['cv']);
        if ($chemin === null) {
            throw new AnalyseException("Aucun CV n'a été déposé. Déposez un CV au format PDF ou DOCX pour lancer l'analyse.");
        }
        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        if ($extension === 'doc') {
            throw new AnalyseException("Le format Word 97-2003 (.doc) ne peut pas être analysé. Déposez votre CV en PDF ou en DOCX pour lancer l'analyse.");
        }
        if (!in_array($extension, ['pdf', 'docx'], true)) {
            throw new AnalyseException('Format de CV non pris en charge (PDF ou DOCX uniquement).');
        }
        $gemini = $this->gemini(); // clé absente : erreur claire avant tout traitement
        $ml = $this->ml();
        if ($ml->etat() === null) {
            // Vérifié AVANT d'appeler Gemini : pas de quota consommé pour rien
            throw new MlException('Le service de Deep Learning (mlservice) est injoignable : lancez « python app.py » dans le dossier mlservice.', 503);
        }

        // Une seule analyse à la fois par stagiaire (double-clic, onglets multiples…)
        $verrou = 'analyse_cv_' . $stagiaireId;
        if ((int)$this->pdo->query('SELECT GET_LOCK(' . $this->pdo->quote($verrou) . ', 0)')->fetchColumn() !== 1) {
            throw new AnalyseException('Une analyse est déjà en cours pour ce stagiaire. Patientez quelques secondes.', 409);
        }

        try {
            $empreinte = hash_file('sha256', $chemin);
            $modele = $gemini->identifiant();
            $source = 'cache';
            $profil = $forcerProfil ? null : $this->profilEnCache($stagiaireId, $empreinte, $modele);

            if ($profil === null) {
                $texte = $this->texteAnonymise($chemin, (string)$stagiaire['prenom'], (string)$stagiaire['nom']);
                $profil = self::validerProfil($gemini->genererJson(self::consignesProfil(), self::demandeProfil($texte, $stagiaire), self::schemaProfil()), $texte);
                $profil['modele'] = $gemini->modele();
                $source = 'texte';
            }

            $candidats = $this->sujetsCandidats((int)$stagiaire['filiere_id']);
            $resultat = ['recommandations' => [], 'details' => [], 'synthese' => '', 'methode' => self::methode(), 'explication' => 'aucune'];
            $recommandable = $profil['est_cv'] && count($profil['competences']) > 0;
            if ($recommandable && count($candidats) > 0) {
                $exigences = $this->exigencesSujets($gemini->rapide(), $candidats);                              // Gemini : sujets -> JSON
                $resultat = self::classer($profil, $candidats, $exigences, (string)$stagiaire['filiere_nom'], $ml); // critères + MLP
                $resultat = $this->expliquer($gemini->rapide((int)Config::get('gemini.explanation_timeout', 30), false), $profil, $resultat);                                // Gemini : explications
            }
            $profil['methode_score'] = $resultat['methode'];
            $profil['details_scores'] = $resultat['details'];
            $profil['explication'] = $resultat['explication'];

            $analyseId = $this->enregistrer($stagiaireId, (string)$stagiaire['cv'], $empreinte, $source, $demandePar, $modele, $profil, $resultat, $candidats);
        } finally {
            $this->pdo->query('SELECT RELEASE_LOCK(' . $this->pdo->quote($verrou) . ')');
        }

        $reponse = $this->derniereAnalyse($stagiaireId, $analyseId);
        if (!$profil['est_cv']) {
            $reponse['message'] = "D'après Gemini, le document déposé ne ressemble pas à un CV : aucune recommandation n'a été calculée. Vérifiez le fichier.";
        } elseif (!$recommandable) {
            $reponse['message'] = "Aucune compétence n'a pu être identifiée dans le CV : aucune recommandation n'a été calculée.";
        } elseif (count($candidats) === 0) {
            $reponse['message'] = 'Aucun sujet disponible pour la filière de ce stagiaire : le profil a été analysé, ajoutez des sujets pour obtenir des recommandations.';
        } elseif ($profil['statut'] === 'verification_requise') {
            $reponse['message'] = 'Le profil nécessite une vérification (voir les points à vérifier) : les recommandations restent indicatives.';
        } elseif ($resultat['explication'] === 'indisponible') {
            $reponse['message'] = "Les scores ont été prédits par le réseau de neurones, mais Gemini n'a pas pu rédiger les explications : un résumé factuel des critères est affiché à la place.";
        }
        return $reponse;
    }

    private function chargerStagiaire(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.nom, s.prenom, s.filiere_id, s.cv, s.statut, f.nom AS filiere_nom, f.niveau AS filiere_niveau
             FROM stagiaires s JOIN filieres f ON f.id = s.filiere_id WHERE s.id = ?'
        );
        $stmt->execute([$id]);
        $s = $stmt->fetch();
        if (!$s) {
            throw new AnalyseException('Stagiaire introuvable.', 404);
        }
        return $s;
    }

    private function profilEnCache(int $stagiaireId, string $empreinte, string $modele): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT profil_json FROM cv_analyses WHERE stagiaire_id = ? AND cv_hash = ? AND modele = ? ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$stagiaireId, $empreinte, $modele]);
        $json = $stmt->fetchColumn();
        $profil = is_string($json) ? json_decode($json, true) : null;
        return is_array($profil) && ($profil['type'] ?? '') === 'gemini' && ($profil['version_prompt'] ?? 0) === self::VERSION_PROMPT ? $profil : null;
    }

    /** Texte extrait sur le serveur puis anonymisé : seul ce texte est transmis à Gemini. */
    private function texteAnonymise(string $chemin, string $prenom, string $nom): string
    {
        try {
            $texte = CvTextExtractor::extraire($chemin)['texte'];
        } catch (CvIllisibleException $e) {
            throw new AnalyseException($e->getMessage());
        }
        if (mb_strlen($texte) < CvTextExtractor::LONGUEUR_MIN) {
            throw new AnalyseException("Le texte du CV est illisible ou trop court (document scanné ou image ?). Déposez un CV PDF ou DOCX contenant du texte sélectionnable.");
        }
        return mb_substr(CvTextExtractor::anonymiser($texte, $prenom, $nom), 0, 20000);
    }

    // =========================================================
    // Étape 1 : profil du CV
    // =========================================================
    private static function consignesProfil(): string
    {
        return <<<TXT
Tu es un expert en recrutement de stagiaires en informatique. Tu analyses le texte d'un CV
(les données personnelles ont été remplacées par des marqueurs entre crochets).
Règles strictes :
- N'invente rien : chaque compétence, expérience ou formation doit apparaître dans le CV.
- Pour chaque compétence, « preuve » cite brièvement (10 mots maximum) l'élément du CV qui la justifie.
- Sois concis : 25 compétences au maximum, les plus importantes d'abord.
- « niveau » (0-100) estime la maîtrise d'après les éléments du CV (projets, durée, contexte).
- N'inclus aucune donnée personnelle (nom, contact, adresse, âge, photo) dans la réponse.
- Si le document n'est pas un CV, mets est_cv à false et laisse les listes vides.
- Réponds en français, uniquement au format JSON demandé.
TXT;
    }

    private static function demandeProfil(string $texte, array $stagiaire): string
    {
        return "Filière déclarée : {$stagiaire['filiere_nom']} ({$stagiaire['filiere_niveau']}).\n\nTexte du CV :\n\"\"\"\n$texte\n\"\"\"";
    }

    private static function schemaProfil(): array
    {
        $chaine = ['type' => 'STRING'];
        $liste = fn(array $props, array $requis) => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => $props, 'required' => $requis]];
        return [
            'type' => 'OBJECT',
            'properties' => [
                'est_cv' => ['type' => 'BOOLEAN'],
                'resume' => $chaine,
                'domaine_principal' => $chaine,
                'niveau' => ['type' => 'STRING', 'enum' => self::NIVEAUX],
                'annees_experience' => ['type' => 'NUMBER'],
                'competences' => $liste([
                    'nom' => $chaine,
                    'categorie' => ['type' => 'STRING', 'enum' => self::CATEGORIES],
                    'niveau' => ['type' => 'INTEGER'],
                    'preuve' => $chaine,
                ], ['nom', 'categorie', 'niveau', 'preuve']),
                'experiences' => $liste(['intitule' => $chaine, 'organisation' => $chaine, 'periode' => $chaine, 'description' => $chaine], ['intitule']),
                'formations' => $liste(['diplome' => $chaine, 'etablissement' => $chaine, 'periode' => $chaine], ['diplome']),
                'langues' => $liste(['langue' => $chaine, 'niveau' => $chaine], ['langue']),
                'soft_skills' => ['type' => 'ARRAY', 'items' => $chaine],
                'points_a_verifier' => ['type' => 'ARRAY', 'items' => $chaine],
            ],
            'required' => ['est_cv', 'resume', 'domaine_principal', 'niveau', 'annees_experience', 'competences', 'experiences', 'formations', 'langues', 'soft_skills', 'points_a_verifier'],
        ];
    }

    /**
     * Validation de la réponse de Gemini (défense en profondeur) : types, bornes,
     * longueurs, doublons, et contrôle que les compétences figurent bien dans le CV.
     */
    public static function validerProfil(array $a, string $texteCv): array
    {
        $estCv = ($a['est_cv'] ?? false) === true;
        $texteNorm = ' ' . self::cle($texteCv, true) . ' ';
        $competences = [];
        $vus = [];
        $nonRetrouvees = 0;
        foreach (self::liste($estCv ? ($a['competences'] ?? null) : null, 40) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $nom = self::texte($c['nom'] ?? '', 60);
            $k = mb_strtolower($nom);
            if ($nom === '' || isset($vus[$k])) {
                continue;
            }
            $vus[$k] = true;
            $retrouvee = str_contains($texteNorm, ' ' . self::cle($nom, true) . ' ') || str_contains($texteNorm, self::cle($nom, true));
            if (!$retrouvee) {
                $nonRetrouvees++;
            }
            $competences[] = [
                'nom' => $nom,
                'categorie' => in_array($c['categorie'] ?? '', self::CATEGORIES, true) ? $c['categorie'] : 'autre',
                'niveau' => self::borne($c['niveau'] ?? 0),
                'preuve' => self::texte($c['preuve'] ?? '', 200),
                'trouvee_dans_cv' => $retrouvee,
            ];
        }
        usort($competences, fn($x, $y) => $y['niveau'] <=> $x['niveau']);

        $raisons = self::textes($a['points_a_verifier'] ?? null, 6, 250);
        if (!$estCv) {
            $raisons[] = "Le document ne semble pas être un CV.";
        }
        if ($competences !== [] && $nonRetrouvees > count($competences) / 2) {
            $raisons[] = 'Plusieurs compétences citées par Gemini ne figurent pas textuellement dans le CV : vérifiez le profil.';
        }
        $objets = function ($valeur, array $champs, int $max) {
            $res = [];
            foreach (self::liste($valeur, $max) as $o) {
                if (!is_array($o)) {
                    continue;
                }
                $ligne = [];
                foreach ($champs as $champ => $long) {
                    $ligne[$champ] = self::texte($o[$champ] ?? '', $long);
                }
                if (reset($ligne) !== '') {
                    $res[] = $ligne;
                }
            }
            return $res;
        };

        $profil = [
            'type' => 'gemini',
            'format' => 1,
            'version_prompt' => self::VERSION_PROMPT,
            'est_cv' => $estCv,
            'statut' => $estCv && $raisons === [] ? 'ok' : 'verification_requise',
            'raisons_verification' => array_values(array_unique($raisons)),
            'resume' => self::texte($a['resume'] ?? '', 700),
            'domaine_principal' => self::texte($a['domaine_principal'] ?? '', 100),
            'niveau' => in_array($a['niveau'] ?? '', self::NIVEAUX, true) ? $a['niveau'] : '',
            'annees_experience' => is_numeric($a['annees_experience'] ?? null) ? max(0.0, min(40.0, round((float)$a['annees_experience'], 1))) : 0.0,
            'competences' => $competences,
            'experiences' => $objets($estCv ? ($a['experiences'] ?? null) : null, ['intitule' => 120, 'organisation' => 120, 'periode' => 60, 'description' => 400], 15),
            'formations' => $objets($estCv ? ($a['formations'] ?? null) : null, ['diplome' => 150, 'etablissement' => 150, 'periode' => 60], 10),
            'langues' => $objets($estCv ? ($a['langues'] ?? null) : null, ['langue' => 40, 'niveau' => 40], 8),
            'soft_skills' => $estCv ? self::textes($a['soft_skills'] ?? null, 10, 60) : [],
        ];
        if ($profil['resume'] === '') {
            $profil['resume'] = count($competences) . ' compétence(s) identifiée(s) dans le CV.';
        }
        return $profil;
    }

    // =========================================================
    // Étape 2 : exigences des sujets (Gemini) — avec cache par sujet
    // =========================================================
    /** Sujets APPROUVÉS et LIBRES de la filière (les propositions non validées sont exclues). */
    private function sujetsCandidats(int $filiereId): array
    {
        $sujets = [];
        foreach (Sujet::candidatsRecommandation($filiereId, self::MAX_SUJETS_CANDIDATS) as $r) {
            $sujets[(int)$r['id']] = [
                'id' => (int)$r['id'],
                'titre' => $r['titre'],
                'description' => mb_substr((string)$r['description'], 0, 1500),
                'competences_requises' => Sujet::listeCompetences($r['competences_requises'] ?? null),
                // true : sujet réservé à la filière du stagiaire · false : ouvert à toutes les filières
                'de_la_filiere' => ($r['filiere'] ?? null) !== null,
            ];
        }
        return $sujets;
    }

    /**
     * Exigences structurées de chaque sujet, lues par Gemini dans le titre et la description :
     * compétences techniques, expériences attendues et formations attendues.
     * Les compétences saisies dans MySQL font foi lorsqu'elles existent.
     * Résultat mis en cache par sujet (le cache est invalidé si le sujet est modifié).
     * @return array<int, array{competences: string[], experiences_attendues: string[], formations_attendues: string[]}>
     */
    private function exigencesSujets(GeminiService $gemini, array $candidats): array
    {
        $dossier = rtrim((string)Config::get('app.cache_dir', dirname(__DIR__, 2) . '/storage/cache'), '/') . '/sujets-ia';
        $exigences = [];
        $aLire = [];
        foreach ($candidats as $id => $c) {
            $empreinte = hash('sha256', json_encode([$gemini->identifiant(), self::VERSION_SUJETS, $c['titre'], $c['description'], $c['competences_requises']], JSON_UNESCAPED_UNICODE));
            $fichier = "$dossier/$empreinte.json";
            $cache = is_file($fichier) ? json_decode((string)file_get_contents($fichier), true) : null;
            if (is_array($cache) && isset($cache['competences'], $cache['experiences_attendues'], $cache['formations_attendues'])) {
                $exigences[$id] = $cache;
            } else {
                $aLire[$id] = $fichier;
            }
        }

        if ($aLire !== []) {
            $sujets = array_map(fn($id) => [
                'sujet_id' => $id,
                'titre' => $candidats[$id]['titre'],
                'description' => $candidats[$id]['description'],
                'competences_declarees' => $candidats[$id]['competences_requises'],
            ], array_keys($aLire));
            $brut = $gemini->genererJson(self::consignesSujets(), "Sujets de stage :\n" . json_encode($sujets, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), self::schemaSujets());
            $lus = self::validerSujets($brut, $candidats);
            if (!is_dir($dossier)) {
                @mkdir($dossier, 0750, true);
            }
            foreach ($aLire as $id => $fichier) {
                // Sujet absent de la réponse : seules les compétences déclarées dans MySQL sont utilisées (non mis en cache)
                $exigences[$id] = $lus[$id] ?? ['competences' => $candidats[$id]['competences_requises'], 'experiences_attendues' => [], 'formations_attendues' => []];
                if (isset($lus[$id])) {
                    @file_put_contents($fichier, json_encode($lus[$id], JSON_UNESCAPED_UNICODE), LOCK_EX);
                }
            }
        }
        return $exigences;
    }

    private static function consignesSujets(): string
    {
        return <<<TXT
Tu es un responsable pédagogique. Pour CHAQUE sujet de stage fourni (identifiant exact), extrais :
- competences : compétences techniques exigées (langages, frameworks, outils, méthodes) ; reprends
  « competences_declarees » si elles sont fournies et complète uniquement avec celles citées dans le texte ;
- experiences_attendues : 2 à 6 mots-clés courts décrivant les expériences ou projets utiles
  (ex. « application web », « API REST », « analyse de données ») ;
- formations_attendues : 1 à 4 domaines de formation pertinents (ex. « informatique », « réseaux », « data science »).
N'invente aucun sujet. N'évalue aucun candidat et ne donne aucun score. Réponds en français, en JSON.
TXT;
    }

    private static function schemaSujets(): array
    {
        $chaines = ['type' => 'ARRAY', 'items' => ['type' => 'STRING']];
        return [
            'type' => 'OBJECT',
            'properties' => [
                'sujets' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => ['sujet_id' => ['type' => 'INTEGER'], 'competences' => $chaines, 'experiences_attendues' => $chaines, 'formations_attendues' => $chaines],
                        'required' => ['sujet_id', 'competences', 'experiences_attendues', 'formations_attendues'],
                    ],
                ],
            ],
            'required' => ['sujets'],
        ];
    }

    /** Ne garde que les identifiants de sujets candidats ; les compétences déclarées dans MySQL font foi. */
    public static function validerSujets(array $brut, array $candidats): array
    {
        $res = [];
        foreach (self::liste($brut['sujets'] ?? null, 60) as $x) {
            if (!is_array($x) || !is_numeric($x['sujet_id'] ?? null)) {
                continue;
            }
            $id = (int)$x['sujet_id'];
            if (!isset($candidats[$id]) || isset($res[$id])) {
                continue; // sujet inconnu (inventé) ou dupliqué : ignoré
            }
            $res[$id] = [
                'competences' => $candidats[$id]['competences_requises'] ?: self::textes($x['competences'] ?? null, 15, 60),
                'experiences_attendues' => self::textes($x['experiences_attendues'] ?? null, 6, 60),
                'formations_attendues' => self::textes($x['formations_attendues'] ?? null, 4, 60),
            ];
        }
        return $res;
    }

    // =========================================================
    // Étape 3 : critères (PHP) + score (réseau de neurones) + classement
    // =========================================================
    public static function methode(): array
    {
        return [
            'moteur' => 'hybride',
            'formule' => 'Score prédit par un réseau de neurones MLP (TensorFlow / Keras, 3 → 8 → 2 → 1) à partir des critères compétences, expérience et formation',
            'description' => "Gemini extrait les informations du CV et des sujets puis rédige les explications ; le serveur calcule les 3 critères "
                . "et le score est prédit par le réseau de neurones entraîné. Gemini ne modifie jamais les scores. Le modèle de démonstration "
                . "est entraîné sur des données synthétiques : les recommandations restent une aide à la décision.",
            'reseau' => '3 → Dense(8, ReLU) → Dense(2, ReLU) → Dense(1, Sigmoid)',
            'cnnUtilise' => false,
        ];
    }

    /**
     * Calcule les 3 critères de chaque sujet, demande le score au MLP,
     * classe par score décroissant et garde les NB_RECOMMANDATIONS meilleurs.
     * @throws MlException si le service de Deep Learning échoue (rien n'est inventé)
     */
    public static function classer(array $profil, array $candidats, array $exigences, string $filiere, MlService $ml): array
    {
        $lignes = [];
        $criteres = [];
        foreach ($candidats as $id => $c) {
            $ex = $exigences[$id] ?? ['competences' => $c['competences_requises'], 'experiences_attendues' => [], 'formations_attendues' => []];
            $criteres[$id] = CompatibiliteService::criteres($profil, $ex, $filiere, (bool)$c['de_la_filiere']) + ['exigences' => array_values($ex['competences'])];
            $lignes[] = [
                'skills_match' => $criteres[$id]['skills_match'],
                'experience_match' => $criteres[$id]['experience_match'],
                'education_match' => $criteres[$id]['education_match'],
            ];
        }
        $scores = array_combine(array_keys($criteres), $ml->predire($lignes));

        arsort($scores); // classement par score prédit décroissant
        $recos = [];
        $details = [];
        foreach (array_slice($scores, 0, self::NB_RECOMMANDATIONS, true) as $id => $p) {
            $cr = $criteres[$id];
            $recos[] = [
                'sujet_id' => $id,
                'titre' => $candidats[$id]['titre'],
                'score' => (int)round($p * 100),
                'raison' => '',
                'competences_correspondantes' => $cr['communes'],
                'competences_manquantes' => $cr['manquantes'],
                'exigences' => $cr['exigences'],
            ];
            $details[(string)$id] = [
                'moteur' => 'hybride',
                'modele' => 'MLP TensorFlow / Keras',
                'criteres' => [
                    'competences' => (int)round($cr['skills_match'] * 100),
                    'experience' => (int)round($cr['experience_match'] * 100),
                    'formation' => (int)round($cr['education_match'] * 100),
                ],
                'entrees' => ['skills_match' => $cr['skills_match'], 'experience_match' => $cr['experience_match'], 'education_match' => $cr['education_match']],
                'scoreModele' => $p,
                'nbExigences' => count($cr['exigences']),
                'nbCommunes' => count($cr['communes']),
                'couverture' => count($cr['exigences']) > 0 ? round(count($cr['communes']) / count($cr['exigences']), 4) : 0.0,
            ];
        }
        return ['recommandations' => $recos, 'details' => $details, 'synthese' => '', 'methode' => self::methode(), 'explication' => 'aucune'];
    }

    // =========================================================
    // Étape 4 : explications rédigées par Gemini (scores inchangés)
    // =========================================================
    private function expliquer(GeminiService $gemini, array $profil, array $resultat): array
    {
        if ($resultat['recommandations'] === []) {
            return $resultat;
        }
        $sujets = array_map(fn($r) => [
            'sujet_id' => $r['sujet_id'],
            'titre' => $r['titre'],
            'score' => $r['score'],
            'criteres' => $resultat['details'][(string)$r['sujet_id']]['criteres'],
            'competences_communes' => $r['competences_correspondantes'],
            'competences_manquantes' => $r['competences_manquantes'],
        ], $resultat['recommandations']);
        $p = [
            'domaine_principal' => $profil['domaine_principal'],
            'niveau' => $profil['niveau'],
            'competences' => array_map(fn($c) => $c['nom'], array_slice($profil['competences'], 0, 20)),
            'experiences' => array_map(fn($e) => $e['intitule'], $profil['experiences']),
            'formations' => array_map(fn($f) => $f['diplome'], $profil['formations']),
        ];
        try {
            $brut = $gemini->genererJson(
                self::consignesExplication(),
                "Profil du stagiaire :\n" . json_encode($p, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                . "\n\nSujets recommandés (scores déjà calculés par le modèle de Deep Learning) :\n" . json_encode($sujets, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                self::schemaExplication()
            );
            return self::appliquerExplications($brut, $resultat);
        } catch (GeminiException $e) {
            // Les scores du modèle restent valides : on affiche un résumé factuel des critères
            return self::appliquerExplications([], $resultat, 'indisponible');
        }
    }

    private static function consignesExplication(): string
    {
        return <<<TXT
Tu expliques à un responsable pédagogique des recommandations de sujets de stage déjà classées.
Les scores ont été calculés par un modèle de Deep Learning à partir de trois critères (compétences,
expérience, formation, notés sur 100) : tu ne dois NI modifier NI recalculer ces scores.
Pour CHAQUE sujet (identifiant exact) : justification de 2 à 3 phrases factuelles qui s'appuient sur
les critères, les compétences communes et les compétences à développer. Ajoute une synthèse globale
d'une ou deux phrases. N'invente aucune compétence. Reste prudent : il s'agit d'une aide à la décision.
Réponds en français, en JSON.
TXT;
    }

    private static function schemaExplication(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'synthese' => ['type' => 'STRING'],
                'explications' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'OBJECT', 'properties' => ['sujet_id' => ['type' => 'INTEGER'], 'justification' => ['type' => 'STRING']], 'required' => ['sujet_id', 'justification']],
                ],
            ],
            'required' => ['synthese', 'explications'],
        ];
    }

    /**
     * Ajoute les justifications de Gemini aux recommandations SANS toucher aux scores ni à l'ordre.
     * Un sujet sans justification reçoit un résumé factuel de ses critères.
     */
    public static function appliquerExplications(array $brut, array $resultat, string $etat = 'gemini'): array
    {
        $textes = [];
        foreach (self::liste($brut['explications'] ?? null, 60) as $x) {
            if (is_array($x) && is_numeric($x['sujet_id'] ?? null)) {
                $t = self::texte($x['justification'] ?? '', 900);
                if ($t !== '' && !isset($textes[(int)$x['sujet_id']])) {
                    $textes[(int)$x['sujet_id']] = $t;
                }
            }
        }
        foreach ($resultat['recommandations'] as $i => $r) {
            $resultat['recommandations'][$i]['raison'] = $textes[$r['sujet_id']]
                ?? self::resumeFactuel($r, $resultat['details'][(string)$r['sujet_id']]['criteres']);
        }
        $resultat['synthese'] = self::texte($brut['synthese'] ?? '', 600);
        $resultat['explication'] = $etat;
        return $resultat;
    }

    private static function resumeFactuel(array $r, array $c): string
    {
        $texte = sprintf('Critères : compétences %d %%, expérience %d %%, formation %d %% → score %d %% prédit par le réseau de neurones.',
            $c['competences'], $c['experience'], $c['formation'], $r['score']);
        if ($r['competences_correspondantes'] !== []) {
            $texte .= ' Compétences communes : ' . implode(', ', $r['competences_correspondantes']) . '.';
        }
        if ($r['competences_manquantes'] !== []) {
            $texte .= ' À développer : ' . implode(', ', $r['competences_manquantes']) . '.';
        }
        return $texte;
    }

    // =========================================================
    // Persistance
    // =========================================================
    private function enregistrer(int $stagiaireId, string $cv, string $empreinte, string $source, string $demandePar,
                                 string $modele, array $profil, array $resultat, array $candidats): int
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'INSERT INTO cv_analyses (stagiaire_id, cv_fichier, cv_hash, modele, source, profil_json, synthese, nb_sujets_analyses, demandee_par)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $stagiaireId, $cv, $empreinte, mb_substr($modele, 0, 80), $source,
                json_encode($profil, JSON_UNESCAPED_UNICODE), $resultat['synthese'], count($candidats), $demandePar,
            ]);
            $analyseId = (int)$this->pdo->lastInsertId();

            $stmt = $this->pdo->prepare(
                'INSERT INTO recommandations_sujets
                 (analyse_id, sujet_id, sujet_titre, rang, score, raison, competences_communes, competences_manquantes, exigences)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($resultat['recommandations'] as $i => $r) {
                $stmt->execute([
                    $analyseId, $r['sujet_id'], mb_substr($r['titre'], 0, 200), $i + 1, $r['score'], $r['raison'],
                    json_encode($r['competences_correspondantes'], JSON_UNESCAPED_UNICODE),
                    json_encode($r['competences_manquantes'], JSON_UNESCAPED_UNICODE),
                    json_encode($r['exigences'], JSON_UNESCAPED_UNICODE),
                ]);
            }
            $this->pdo->commit();
            return $analyseId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================
    // Lecture (analyses Gemini + historique : ancien moteur et CNN)
    // =========================================================
    /** Dernière analyse enregistrée (ou une analyse précise), au format attendu par Angular. */
    public function derniereAnalyse(int $stagiaireId, ?int $analyseId = null): ?array
    {
        if ($analyseId !== null) {
            $stmt = $this->pdo->prepare('SELECT *, UNIX_TIMESTAMP(created_at) AS ts FROM cv_analyses WHERE id = ? AND stagiaire_id = ?');
            $stmt->execute([$analyseId, $stagiaireId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT *, UNIX_TIMESTAMP(created_at) AS ts FROM cv_analyses WHERE stagiaire_id = ? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$stagiaireId]);
        }
        $a = $stmt->fetch();
        if (!$a) {
            return null;
        }
        $profil = json_decode((string)$a['profil_json'], true) ?: [];
        $type = (string)($profil['type'] ?? '');
        $details = in_array($type, ['gemini', 'cnn'], true) && is_array($profil['details_scores'] ?? null) ? $profil['details_scores'] : [];

        $stmt = $this->pdo->prepare('SELECT * FROM recommandations_sujets WHERE analyse_id = ? ORDER BY rang');
        $stmt->execute([(int)$a['id']]);
        $recos = [];
        foreach ($stmt->fetchAll() as $r) {
            $sujetId = $r['sujet_id'] !== null ? (int)$r['sujet_id'] : null;
            $recos[] = [
                'sujetId' => $sujetId,
                'sujetTitre' => $r['sujet_titre'],
                'rang' => (int)$r['rang'],
                'score' => (int)$r['score'],
                'raison' => $r['raison'],
                'competencesCommunes' => json_decode((string)$r['competences_communes'], true) ?: [],
                'competencesManquantes' => json_decode((string)$r['competences_manquantes'], true) ?: [],
                'exigences' => json_decode((string)$r['exigences'], true) ?: [],
                'detailsScore' => $sujetId !== null ? ($details[(string)$sujetId] ?? null) : null,
            ];
        }

        $stmt = $this->pdo->prepare('SELECT cv FROM stagiaires WHERE id = ?');
        $stmt->execute([$stagiaireId]);
        $cvActuel = $stmt->fetchColumn();

        $commun = [
            'analyseId' => (int)$a['id'],
            'stagiaireId' => $stagiaireId,
            'date' => gmdate(DATE_ATOM, (int)$a['ts']),
            'modele' => $a['modele'],
            'source' => $a['source'],
            'demandeePar' => $a['demandee_par'],
            'nbSujetsAnalyses' => (int)$a['nb_sujets_analyses'],
            'cvAnalyse' => true,
            'cvModifieDepuis' => $cvActuel !== $a['cv_fichier'],
            'profil' => (string)($profil['resume'] ?? ''),
            'synthese' => (string)$a['synthese'],
            'recommandations' => $recos,
        ];

        if ($type === 'cnn') {
            // Analyse historique réalisée par l'ancien modèle CNN : affichée telle quelle
            $cnn = $profil['cnn'] ?? [];
            return $commun + [
                'moteur' => 'cnn',
                'statut' => $profil['statut'] ?? 'verification_requise',
                'raisonsVerification' => $profil['raisons_verification'] ?? [],
                'texteLisible' => (bool)($profil['texte_lisible'] ?? false),
                'cnn' => [
                    'entraine' => (bool)($cnn['entraine'] ?? false),
                    'version' => $cnn['version'] ?? null,
                    'classePredite' => $cnn['classe_predite'] ?? null,
                    'libellePredit' => $cnn['libelle_predit'] ?? null,
                    'confiance' => $cnn['confiance'] ?? null,
                    'fiable' => (bool)($cnn['fiable'] ?? false),
                    'seuil' => $cnn['seuil_confiance'] ?? null,
                    'pagesAnalysees' => (int)($cnn['pages_analysees'] ?? 0),
                    'nbPagesDocument' => (int)($cnn['nb_pages_document'] ?? 0),
                    'rendu' => $cnn['rendu'] ?? 'pdf',
                    'probabilites' => $cnn['probabilites'] ?? [],
                ],
                'competencesExtraites' => $profil['competences'] ?? [],
                'domainesCompetences' => array_map(fn($d) => [
                    'domaine' => $d['domaine'], 'libelle' => $d['libelle'], 'nbCompetences' => (int)$d['nb_competences'],
                ], $profil['domaines_competences'] ?? []),
                'methodeScore' => $profil['methode_score'] ?? null,
                'competences' => [],
                'profilDetaille' => null,
            ];
        }

        // Gemini (actuel) et ancien moteur historique partagent le même profil détaillé
        $gemini = $type === 'gemini';
        $competences = $gemini ? ($profil['competences'] ?? []) : ($profil['competences_techniques'] ?? []);
        $parCategorie = fn(string $cat) => array_values(array_map(fn($c) => $c['nom'], array_filter($competences, fn($c) => ($c['categorie'] ?? '') === $cat)));
        return $commun + [
            'moteur' => $gemini ? 'gemini' : 'historique',
            'statut' => $gemini ? ($profil['statut'] ?? 'verification_requise') : null,
            'raisonsVerification' => $gemini ? ($profil['raisons_verification'] ?? []) : [],
            'texteLisible' => true,
            'cnn' => null,
            'competencesExtraites' => [],
            'domainesCompetences' => [],
            // Analyses antérieures (Gemini seul) : leur méthode enregistrée est conservée telle quelle
            'methodeScore' => $gemini ? ($profil['methode_score'] ?? null) : null,
            'competences' => array_map(fn($c) => ['nom' => $c['nom'], 'niveau' => (int)$c['niveau']], array_slice($competences, 0, 8)),
            'profilDetaille' => [
                'domainePrincipal' => $profil['domaine_principal'] ?? '',
                'niveau' => $profil['niveau'] ?? '',
                'anneesExperience' => $profil['annees_experience'] ?? 0,
                'competences' => array_map(fn($c) => [
                    'nom' => $c['nom'], 'niveau' => (int)$c['niveau'], 'categorie' => $c['categorie'] ?? '', 'preuve' => $c['preuve'] ?? '',
                ], $competences),
                'langages' => $gemini ? $parCategorie('langage') : ($profil['langages'] ?? []),
                'frameworks' => $gemini ? $parCategorie('framework') : ($profil['frameworks'] ?? []),
                'experiences' => $profil['experiences'] ?? [],
                'formations' => $profil['formations'] ?? [],
                'langues' => $profil['langues'] ?? [],
                'softSkills' => $profil['soft_skills'] ?? [],
            ],
        ];
    }

    /** Synthèse de la dernière analyse de chaque stagiaire (vue administrateur). */
    public function listeAnalyses(): array
    {
        $sql = 'SELECT a.id, a.stagiaire_id, UNIX_TIMESTAMP(a.created_at) AS ts, a.modele, a.source, a.demandee_par, a.profil_json,
                       s.nom, s.prenom, s.statut, s.filiere_id,
                       (SELECT COUNT(*) FROM cv_analyses a2 WHERE a2.stagiaire_id = a.stagiaire_id) AS nb_analyses,
                       r.sujet_id AS top_sujet_id, r.sujet_titre AS top_sujet_titre, r.score AS top_score
                FROM cv_analyses a
                JOIN stagiaires s ON s.id = a.stagiaire_id
                LEFT JOIN recommandations_sujets r ON r.analyse_id = a.id AND r.rang = 1
                WHERE a.id = (SELECT MAX(a3.id) FROM cv_analyses a3 WHERE a3.stagiaire_id = a.stagiaire_id)
                ORDER BY a.id DESC';
        $liste = [];
        foreach ($this->pdo->query($sql)->fetchAll() as $r) {
            $profil = json_decode((string)$r['profil_json'], true) ?: [];
            $type = (string)($profil['type'] ?? '');
            if ($type === 'gemini') {
                $moteur = 'gemini';
                $statut = $profil['statut'] ?? 'verification_requise';
                $domaine = (string)($profil['domaine_principal'] ?? '');
                $niveau = (string)($profil['niveau'] ?? '');
                $cles = array_map(fn($c) => $c['nom'], array_slice($profil['competences'] ?? [], 0, 5));
            } elseif ($type === 'cnn') {
                $cnn = $profil['cnn'] ?? [];
                $moteur = 'cnn';
                $statut = $profil['statut'] ?? 'verification_requise';
                $domaine = !empty($cnn['fiable']) ? (string)($cnn['libelle_predit'] ?? '') : '';
                $niveau = $statut === 'ok' ? 'Analyse fiable' : 'Vérification requise';
                $cles = array_map(fn($c) => $c['nom'], array_slice($profil['competences'] ?? [], 0, 5));
            } else {
                $moteur = 'historique';
                $statut = null;
                $domaine = (string)($profil['domaine_principal'] ?? '');
                $niveau = (string)($profil['niveau'] ?? '');
                $cles = array_map(fn($c) => $c['nom'], array_slice($profil['competences_techniques'] ?? [], 0, 5));
            }
            $liste[] = [
                'analyseId' => (int)$r['id'],
                'stagiaireId' => (int)$r['stagiaire_id'],
                'nom' => $r['nom'],
                'prenom' => $r['prenom'],
                'statut' => $r['statut'],
                'filiereId' => (int)$r['filiere_id'],
                'date' => gmdate(DATE_ATOM, (int)$r['ts']),
                'modele' => $r['modele'],
                'moteur' => $moteur,
                'statutAnalyse' => $statut,
                'demandeePar' => $r['demandee_par'],
                'nbAnalyses' => (int)$r['nb_analyses'],
                'domainePrincipal' => $domaine,
                'niveau' => $niveau,
                'competencesCles' => $cles,
                'meilleurSujetId' => $r['top_sujet_id'] !== null ? (int)$r['top_sujet_id'] : null,
                'meilleurSujetTitre' => $r['top_sujet_titre'],
                'meilleurScore' => $r['top_score'] !== null ? (int)$r['top_score'] : null,
            ];
        }
        return $liste;
    }

    // =========================================================
    // Outils de validation
    // =========================================================
    private static function liste($valeur, int $max): array
    {
        return is_array($valeur) ? array_slice(array_values($valeur), 0, $max) : [];
    }

    private static function texte($valeur, int $max): string
    {
        if (!is_string($valeur) && !is_numeric($valeur)) {
            return '';
        }
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$valeur)) ?? '');
        return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
    }

    private static function textes($valeur, int $maxElements, int $maxLongueur): array
    {
        $res = [];
        foreach (self::liste($valeur, $maxElements * 2) as $v) {
            $t = self::texte($v, $maxLongueur);
            if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $res), true)) {
                $res[] = $t;
            }
            if (count($res) >= $maxElements) {
                break;
            }
        }
        return $res;
    }

    private static function borne($valeur): int
    {
        return is_numeric($valeur) ? max(0, min(100, (int)round((float)$valeur))) : 0;
    }

    /** Forme normalisée (minuscules, sans accents ni ponctuation) pour comparer des compétences. */
    public static function cle(string $texte, bool $garderEspaces = false): string
    {
        $t = mb_strtolower($texte, 'UTF-8');
        if (class_exists('Normalizer')) {
            $t = preg_replace('/\p{Mn}+/u', '', (string)\Normalizer::normalize($t, \Normalizer::FORM_D)) ?? $t;
        }
        $t = preg_replace($garderEspaces ? '/[^a-z0-9+#.\s]/u' : '/[^a-z0-9+#]/u', $garderEspaces ? ' ' : '', $t) ?? $t;
        return $garderEspaces ? trim(preg_replace('/\s+/', ' ', $t) ?? $t) : $t;
    }
}
