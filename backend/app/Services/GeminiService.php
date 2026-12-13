<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Client de l'API Google Gemini (generateContent) — point d'appel UNIQUE de l'IA.
 *
 *  - la clé GEMINI_API_KEY est lue dans backend/.env et envoyée dans l'en-tête
 *    x-goog-api-key (jamais dans l'URL, jamais transmise à Angular) ;
 *  - sortie JSON imposée (responseMimeType + responseSchema), puis décodée ;
 *  - erreurs traduites en messages clairs : clé invalide, quota dépassé (429),
 *    service indisponible, délai dépassé, réponse bloquée ou illisible ;
 *  - une seule nouvelle tentative pour les erreurs temporaires (429/500/503) ;
 *  - aucun résultat de remplacement n'est jamais produit : en cas d'échec,
 *    une GeminiException est levée.
 */
final class GeminiService
{
    private const URL_PAR_DEFAUT = 'https://generativelanguage.googleapis.com/v1beta';

    /** @param string[] $secours modèles de secours */
    private function __construct(
        private string $cle,
        private string $modele,
        private string $baseUrl,
        private int $timeout,
        private float $temperature,
        private array $secours = [],
        private string $niveauReflexion = '',
        private string $certificats = '',
        private bool $relance = true
    ) {
    }

    public static function depuisConfiguration(): self
    {
        if (!function_exists('curl_init')) {
            throw new GeminiException("L'extension PHP cURL est requise pour joindre Gemini (activez extension=curl dans php.ini).", 500);
        }
        $cle = trim((string)Config::get('gemini.api_key', ''));
        if ($cle === '') {
            throw new GeminiException("L'analyse par Gemini n'est pas configurée : renseignez GEMINI_API_KEY dans backend/.env.", 503);
        }
        $nomValide = fn(string $m): bool => (bool)preg_match('/^[A-Za-z0-9.\-_]{1,80}$/', $m);
        $modele = trim((string)Config::get('gemini.model', 'gemini-3.6-flash'));
        if (!$nomValide($modele)) {
            throw new GeminiException('GEMINI_MODEL est invalide.', 500);
        }
        $secours = array_values(array_unique(array_filter(
            array_map('trim', explode(',', (string)Config::get('gemini.fallback_models', ''))),
            fn(string $m) => $m !== '' && $m !== $modele && $nomValide($m)
        )));
        $url = rtrim((string)Config::get('gemini.api_url', self::URL_PAR_DEFAUT), '/');
        if (!preg_match('#^https://#i', $url) && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#i', $url)) {
            // HTTP en clair uniquement pour un serveur local de test
            throw new GeminiException('GEMINI_API_URL doit utiliser HTTPS.', 500);
        }
        $niveau = strtolower(trim((string)Config::get('gemini.thinking_level', '')));
        if (!in_array($niveau, ['', 'minimal', 'low', 'medium', 'high'], true)) {
            $niveau = '';
        }
        return new self(
            $cle,
            $modele,
            $url,
            max(10, (int)Config::get('gemini.timeout', 90)),
            (float)Config::get('gemini.temperature', 0.2),
            $secours,
            $niveau,
            self::trouverCertificats((string)Config::get('gemini.ca_bundle', ''))
        );
    }

    /**
     * Fichier de certificats racine à utiliser. Sous XAMPP (Windows), php.ini n'en
     * définit souvent aucun : cURL échoue alors avec l'erreur 60. On utilise dans
     * l'ordre : GEMINI_CA_BUNDLE, curl.cainfo/openssl.cafile de php.ini, puis
     * le fichier fourni avec le projet (backend/config/cacert.pem).
     */
    private static function trouverCertificats(string $configure): string
    {
        $configure = trim($configure);
        if ($configure !== '' && is_file($configure)) {
            return $configure;
        }
        foreach (['curl.cainfo', 'openssl.cafile'] as $option) {
            $valeur = (string)ini_get($option);
            if ($valeur !== '' && is_file($valeur)) {
                return ''; // php.ini est déjà correctement configuré
            }
        }
        $fourni = dirname(__DIR__, 2) . '/config/cacert.pem';
        return is_file($fourni) ? $fourni : '';
    }

    /**
     * Variante pour les tâches simples (exigences des sujets, explications) :
     * modèle rapide (GEMINI_MODEL_RAPIDE), réflexion minimale, avec le modèle
     * principal comme secours. Sans modèle rapide configuré : même modèle.
     */
    public function rapide(?int $timeout = null, bool $relance = true): self
    {
        $rapide = trim((string)Config::get('gemini.fast_model', ''));
        $copie = clone $this;
        if ($rapide !== '' && $rapide !== $this->modele && preg_match('/^[A-Za-z0-9.\-_]{1,80}$/', $rapide)) {
            $copie->modele = $rapide;
            $copie->secours = array_values(array_unique(array_merge([$this->modele], $this->secours)));
            $copie->secours = array_values(array_filter($copie->secours, fn($m) => $m !== $rapide));
        }
        $niveau = strtolower(trim((string)Config::get('gemini.fast_thinking_level', 'minimal')));
        $copie->niveauReflexion = in_array($niveau, ['minimal', 'low', 'medium', 'high'], true) ? $niveau : '';
        if ($timeout !== null) {
            $copie->timeout = max(10, $timeout);
        }
        $copie->relance = $relance;
        return $copie;
    }

    public function modele(): string
    {
        return $this->modele;
    }

    /** Nom enregistré dans cv_analyses.modele (sert aussi de clé de cache). */
    public function identifiant(): string
    {
        return 'gemini:' . $this->modele;
    }

    /**
     * Génère une réponse JSON conforme au schéma fourni.
     * @return array réponse décodée
     * @throws GeminiException
     */
    public function genererJson(string $instructions, string $contenu, array $schema): array
    {
        $config = [
            'temperature' => $this->temperature,
            'responseMimeType' => 'application/json',
            'responseSchema' => $schema,
        ];
        if ($this->niveauReflexion !== '') {
            // Réflexion réduite : réponses plus rapides (évite « Gemini n'a pas répondu à temps »)
            $config['thinkingConfig'] = ['thinkingLevel' => $this->niveauReflexion];
        }
        $corps = [
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $contenu]]]],
            'generationConfig' => $config,
        ];

        $derniere = null;
        $modeles = array_merge([$this->modele], $this->secours);
        foreach ($modeles as $i => $modele) {
            $tentative = 0;
            while (true) {
                try {
                    return $this->appeler($corps, $modele);
                } catch (GeminiException $e) {
                    $derniere = $e;
                    // Paramètre refusé par un modèle (ex. thinkingConfig) : on réessaie sans
                    if ($e->cause === 'parametres' && isset($corps['generationConfig']['thinkingConfig'])) {
                        unset($corps['generationConfig']['thinkingConfig']);
                        continue;
                    }
                    if ($e->temporaire && $this->relance && ++$tentative <= 1) {
                        usleep(PHP_SAPI === 'cli' ? 0 : 2_000_000); // courte pause avant la seconde tentative
                        continue;
                    }
                    break;
                }
            }
            // On ne passe au modèle de secours que si le problème vient du modèle
            // (quota, surcharge, délai, modèle introuvable) — jamais pour une clé invalide.
            if ((!$derniere->temporaire && $derniere->cause !== 'modele') || !$this->relance) {
                throw $derniere;
            }
            if (isset($modeles[$i + 1])) {
                Logger::erreur("[gemini] échec avec $modele, essai du modèle de secours {$modeles[$i + 1]}");
            }
        }
        throw $derniere ?? new GeminiException('Erreur inattendue de l\'API Gemini.', 502);
    }

    private function appeler(array $corps, string $modele): array
    {
        $url = sprintf('%s/models/%s:generateContent', $this->baseUrl, rawurlencode($modele));
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'x-goog-api-key: ' . $this->cle,
            ],
            CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($this->certificats !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $this->certificats);
        }
        $debut = microtime(true);
        $reponse = curl_exec($ch);
        $duree = microtime(true) - $debut;
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        $erreurCurl = curl_error($ch);
        curl_close($ch);

        if ($reponse === false || $errno !== 0) {
            Logger::erreur("[gemini] erreur réseau cURL $errno : " . mb_substr($erreurCurl, 0, 200));
            if (in_array($errno, [35, 51, 58, 60, 77], true)) {
                throw new GeminiException("Connexion HTTPS à Gemini impossible (certificats SSL). Vérifiez que backend/config/cacert.pem existe ou renseignez GEMINI_CA_BUNDLE dans backend/.env.", 503);
            }
            if ($errno === 6) {
                throw new GeminiException("Adresse de l'API Gemini introuvable : vérifiez la connexion Internet du serveur (DNS).", 503, true);
            }
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                throw new GeminiException("Gemini n'a pas répondu à temps. Réessayez dans quelques instants.", 504, true);
            }
            throw new GeminiException("Impossible de joindre l'API Gemini : vérifiez la connexion Internet du serveur.", 503, true);
        }

        $donnees = json_decode((string)$reponse, true);
        if ($duree > 1) {
            Logger::info(sprintf('[gemini] %s : réponse HTTP %d en %.1f s', $modele, $code, $duree));
        }
        if ($code < 200 || $code >= 300) {
            $statut = is_array($donnees) ? (string)($donnees['error']['status'] ?? '') : '';
            $message = is_array($donnees) ? (string)($donnees['error']['message'] ?? '') : '';
            $raison = is_array($donnees) ? (string)json_encode($donnees['error']['details'] ?? '') : '';
            // Le message de Google peut citer la requête : on ne journalise qu'un extrait, jamais la clé
            Logger::erreur(sprintf('[gemini] HTTP %d %s : %s', $code, $statut, mb_substr(str_replace($this->cle, '***', $message), 0, 200)));
            throw match (true) {
                str_contains($raison, 'ACCESS_TOKEN_TYPE_UNSUPPORTED') || str_contains($message, 'Expected OAuth 2')
                    => new GeminiException("Clé Gemini refusée par Google (type de clé non accepté). Créez une nouvelle clé sur https://aistudio.google.com/apikey et collez-la dans GEMINI_API_KEY.", 502),
                str_contains($raison, 'API_KEY_INVALID') || str_contains($message, 'API key not valid') || str_contains($message, 'API key expired')
                    => new GeminiException("Clé GEMINI_API_KEY invalide ou expirée : générez une nouvelle clé sur https://aistudio.google.com/apikey.", 502),
                $code === 429 || $statut === 'RESOURCE_EXHAUSTED' => new GeminiException('Quota de l\'API Gemini atteint. Réessayez plus tard.', 429, true),
                $code === 401 || $code === 403 || str_contains($message, 'API key') || $statut === 'PERMISSION_DENIED' || $statut === 'UNAUTHENTICATED'
                    => new GeminiException("Accès à Gemini refusé : la clé GEMINI_API_KEY est invalide ou n'est pas autorisée.", 502),
                $code === 404 => new GeminiException("Modèle Gemini « $modele » introuvable : vérifiez GEMINI_MODEL dans backend/.env.", 502, false, 'modele'),
                $code === 400 && str_contains($message, 'location') => new GeminiException("L'API Gemini n'est pas disponible depuis la région du serveur.", 502),
                $code === 400 => new GeminiException('Requête refusée par Gemini (contenu ou paramètres invalides).', 502, false, 'parametres'),
                $code >= 500 => new GeminiException('Gemini est temporairement indisponible. Réessayez plus tard.', 503, true),
                default => new GeminiException('Erreur inattendue de l\'API Gemini.', 502),
            };
        }
        if (!is_array($donnees)) {
            throw new GeminiException('Réponse illisible de l\'API Gemini.', 502);
        }
        if (!empty($donnees['promptFeedback']['blockReason'])) {
            throw new GeminiException('Gemini a refusé de traiter ce document (filtre de sécurité).', 422);
        }
        $candidat = $donnees['candidates'][0] ?? null;
        $fin = (string)($candidat['finishReason'] ?? '');
        if ($fin === 'SAFETY' || $fin === 'RECITATION' || $fin === 'PROHIBITED_CONTENT' || $fin === 'BLOCKLIST') {
            throw new GeminiException('Gemini a interrompu la réponse (filtre de sécurité).', 422);
        }
        if ($fin === 'MAX_TOKENS') {
            throw new GeminiException('La réponse de Gemini a été tronquée. Réessayez.', 502, true);
        }
        $texte = '';
        foreach ((array)($candidat['content']['parts'] ?? []) as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && empty($part['thought'])) {
                $texte .= $part['text'];
            }
        }
        $texte = trim($texte);
        // Tolère un éventuel bloc ```json … ```
        $texte = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $texte) ?? $texte;
        $json = json_decode($texte, true);
        if (!is_array($json)) {
            Logger::erreur('[gemini] JSON invalide reçu (' . mb_strlen($texte) . ' caractères)');
            throw new GeminiException('Gemini a renvoyé une réponse qui n\'est pas un JSON valide. Réessayez.', 502, true);
        }
        return $json;
    }
}
