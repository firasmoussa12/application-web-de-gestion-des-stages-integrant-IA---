<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Client du microservice Python de Deep Learning (mlservice/app.py).
 *
 *  - envoie uniquement les 3 critères numériques (0 à 1) de chaque couple CV / sujet ;
 *  - reçoit le score prédit par le MLP TensorFlow / Keras (0 à 1) ;
 *  - vérifie la réponse (nombre de scores, bornes) ;
 *  - en cas d'erreur, lève une MlException : aucun score n'est jamais inventé.
 */
final class MlService
{
    private function __construct(private string $url, private string $jeton, private int $timeout)
    {
    }

    public static function depuisConfiguration(): self
    {
        if (!function_exists('curl_init')) {
            throw new MlException("L'extension PHP cURL est requise pour joindre le service de Deep Learning.", 500);
        }
        $url = rtrim((string)Config::get('ml.url', 'http://127.0.0.1:5000'), '/');
        if (!preg_match('#^https?://#i', $url)) {
            throw new MlException('ML_SERVICE_URL est invalide (http:// ou https:// attendu).', 500);
        }
        return new self($url, trim((string)Config::get('ml.token', '')), max(2, (int)Config::get('ml.timeout', 15)));
    }

    /**
     * Prédit un score (0 à 1) pour chaque ligne de critères.
     * @param array<int, array{skills_match: float, experience_match: float, education_match: float}> $criteres
     * @return float[] scores dans le même ordre que $criteres
     * @throws MlException
     */
    public function predire(array $criteres): array
    {
        if ($criteres === []) {
            return [];
        }
        $lignes = [];
        foreach ($criteres as $c) {
            $ligne = [];
            foreach (['skills_match', 'experience_match', 'education_match'] as $cle) {
                $v = $c[$cle] ?? null;
                if ((!is_float($v) && !is_int($v)) || $v < 0 || $v > 1) {
                    throw new MlException("Critère « $cle » invalide : valeur attendue entre 0 et 1.", 500);
                }
                $ligne[$cle] = round((float)$v, 4);
            }
            $lignes[] = $ligne;
        }

        [$code, $donnees] = $this->appeler('POST', '/predict', ['criteres' => $lignes]);
        if ($code !== 200) {
            $detail = is_array($donnees) ? (string)($donnees['erreur'] ?? '') : '';
            Logger::erreur("[ml] HTTP $code " . mb_substr($detail, 0, 200));
            throw new MlException($code === 401
                ? 'Accès au service de Deep Learning refusé : vérifiez ML_SERVICE_TOKEN.'
                : 'Le service de Deep Learning a refusé la requête' . ($detail !== '' ? ' : ' . $detail : '.'), 502);
        }
        $scores = is_array($donnees) ? ($donnees['scores'] ?? null) : null;
        if (!is_array($scores) || count($scores) !== count($lignes)) {
            throw new MlException('Réponse incohérente du service de Deep Learning (nombre de scores).', 502);
        }
        $res = [];
        foreach ($scores as $s) {
            if ((!is_int($s) && !is_float($s)) || $s < 0 || $s > 1) {
                throw new MlException('Réponse incohérente du service de Deep Learning (score hors de [0, 1]).', 502);
            }
            $res[] = (float)$s;
        }
        return $res;
    }

    /** État du service (GET /health) pour le tableau de bord administrateur ; null s'il est injoignable. */
    public function etat(): ?array
    {
        try {
            [$code, $donnees] = $this->appeler('GET', '/health', null, 2);
        } catch (MlException) {
            return null;
        }
        return $code === 200 && is_array($donnees) && ($donnees['statut'] ?? '') === 'ok' ? $donnees : null;
    }

    /** @return array{0: int, 1: mixed} code HTTP et JSON décodé */
    private function appeler(string $methode, string $chemin, ?array $corps, ?int $timeout = null): array
    {
        $ch = curl_init($this->url . $chemin);
        $entetes = ['Accept: application/json'];
        if ($this->jeton !== '') {
            $entetes[] = 'X-ML-Token: ' . $this->jeton;
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $timeout ?? $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ];
        if ($methode === 'POST') {
            $entetes[] = 'Content-Type: application/json';
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_THROW_ON_ERROR);
        }
        $options[CURLOPT_HTTPHEADER] = $entetes;
        curl_setopt_array($ch, $options);
        $reponse = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($reponse === false || $errno !== 0) {
            Logger::erreur("[ml] service injoignable (cURL $errno)");
            throw new MlException($errno === CURLE_OPERATION_TIMEDOUT
                ? "Le service de Deep Learning n'a pas répondu à temps. Réessayez dans quelques instants."
                : 'Le service de Deep Learning (mlservice) est injoignable : lancez « python app.py » dans le dossier mlservice.', 503);
        }
        return [$code, json_decode((string)$reponse, true)];
    }
}
