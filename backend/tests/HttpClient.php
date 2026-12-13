<?php

declare(strict_types=1);

namespace Tests;

/** Client HTTP de test : cookie de session, jeton CSRF, JSON et multipart. */
final class HttpClient
{
    private string $cookies;
    public ?string $csrf = null;
    public array $derniereReponse = [];

    public function __construct(private string $base, public string $origine = 'http://localhost:4200')
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'gsck');
    }

    public function __destruct()
    {
        @unlink($this->cookies);
    }

    /** @return array{statut:int, json:mixed, corps:string, type:string} */
    public function requete(string $methode, string $chemin, mixed $donnees = null, array $fichiers = [], array $entetes = [], bool $avecCsrf = true): array
    {
        $ch = curl_init($this->base . $chemin);
        $h = ['Accept: application/json', 'Origin: ' . $this->origine];
        if ($avecCsrf && $this->csrf) {
            $h[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $opts = [
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 30,
        ];
        if ($fichiers !== []) {
            $champs = is_array($donnees) ? $donnees : [];
            foreach ($fichiers as $nom => [$chemin, $type, $nomFichier]) {
                $champs[$nom] = new \CURLFile($chemin, $type, $nomFichier);
            }
            $opts[CURLOPT_POSTFIELDS] = $champs;
        } elseif ($donnees !== null) {
            $h[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($donnees, JSON_UNESCAPED_UNICODE);
        }
        $opts[CURLOPT_HTTPHEADER] = array_merge($h, $entetes);
        curl_setopt_array($ch, $opts);
        $brut = (string)curl_exec($ch);
        $statut = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $tailleEntetes = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        $corps = substr($brut, $tailleEntetes);
        $json = str_contains($type, 'json') ? json_decode($corps, true) : null;
        return $this->derniereReponse = ['statut' => $statut, 'json' => $json, 'corps' => $corps, 'type' => $type, 'entetes' => substr($brut, 0, $tailleEntetes)];
    }

    public function get(string $c): array { return $this->requete('GET', $c); }
    public function post(string $c, mixed $d = [], array $f = []): array { return $this->requete('POST', $c, $d, $f); }
    public function put(string $c, mixed $d = []): array { return $this->requete('PUT', $c, $d); }
    public function patch(string $c, mixed $d = []): array { return $this->requete('PATCH', $c, $d); }
    public function delete(string $c, mixed $d = null): array { return $this->requete('DELETE', $c, $d); }

    public function connecter(string $identifiant, string $mdp): array
    {
        $r = $this->post('/auth/login', ['username' => $identifiant, 'password' => $mdp]);
        $this->csrf = $r['json']['data']['csrfToken'] ?? null;
        return $r;
    }
}
