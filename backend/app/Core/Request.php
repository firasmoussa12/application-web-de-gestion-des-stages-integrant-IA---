<?php

declare(strict_types=1);

namespace App\Core;

/** Requête HTTP entrante (méthode, chemin d'API, paramètres, corps JSON ou multipart). */
final class Request
{
    private array $params = [];
    private array $attributs = [];
    private ?array $corps = null;

    public function __construct(
        private string $methode,
        private string $chemin,
        private array $query = [],
        private array $post = [],
        private array $fichiers = [],
        private array $serveur = [],
        private ?string $brut = null
    ) {
    }

    public static function depuisGlobales(): self
    {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $chemin = rawurldecode((string)(parse_url($uri, PHP_URL_PATH) ?? '/'));
        // Le préfixe d'installation (ex. /stage/stage-gemini/backend) est ignoré :
        // tout ce qui suit « /api » est le chemin de la route.
        $pos = strpos($chemin, '/api/');
        if ($pos !== false) {
            $chemin = substr($chemin, $pos + 4);
        } elseif (str_ends_with($chemin, '/api')) {
            $chemin = '/';
        }
        $chemin = '/' . trim($chemin, '/');

        return new self(
            strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $chemin,
            $_GET,
            $_POST,
            $_FILES,
            $_SERVER
        );
    }

    public function methode(): string { return $this->methode; }
    public function chemin(): string { return $this->chemin; }

    public function estEcriture(): bool
    {
        return !in_array($this->methode, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    /** Corps de la requête : JSON (application/json) ou champs multipart. */
    public function corps(): array
    {
        if ($this->corps !== null) {
            return $this->corps;
        }
        $type = (string)($this->serveur['CONTENT_TYPE'] ?? '');
        if (stripos($type, 'multipart/form-data') !== false || stripos($type, 'application/x-www-form-urlencoded') !== false) {
            return $this->corps = $this->post;
        }
        $brut = $this->brut ?? (string)file_get_contents('php://input');
        if ($brut === '' || strlen($brut) > 1_048_576) { // 1 Mo de JSON maximum
            return $this->corps = [];
        }
        $donnees = json_decode($brut, true);
        if ($brut !== '' && !is_array($donnees)) {
            throw HttpException::badRequest('Corps de requête JSON invalide.');
        }
        return $this->corps = $donnees ?? [];
    }

    public function input(string $cle, mixed $defaut = null): mixed
    {
        return $this->corps()[$cle] ?? $defaut;
    }

    public function query(string $cle, mixed $defaut = null): mixed
    {
        $v = $this->query[$cle] ?? $defaut;
        return is_array($v) ? $defaut : $v;
    }

    public function fichier(string $nom): ?array
    {
        $f = $this->fichiers[$nom] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $f;
    }

    public function aDesFichiers(): bool
    {
        return $this->fichiers !== [];
    }

    public function entete(string $nom): ?string
    {
        $cle = 'HTTP_' . strtoupper(str_replace('-', '_', $nom));
        $v = $this->serveur[$cle] ?? null;
        return is_string($v) ? $v : null;
    }

    public function serveur(string $cle): mixed
    {
        return $this->serveur[$cle] ?? null;
    }

    public function ip(): string
    {
        return (string)($this->serveur['REMOTE_ADDR'] ?? 'cli');
    }

    /** Paramètres de route ({id}…). */
    public function definirParams(array $params): void { $this->params = $params; }
    public function param(string $nom): ?string { return $this->params[$nom] ?? null; }

    public function paramId(string $nom = 'id'): int
    {
        $v = $this->param($nom);
        if ($v === null || !ctype_digit($v) || (int)$v <= 0) {
            throw HttpException::badRequest('Identifiant invalide.');
        }
        return (int)$v;
    }

    /** Attributs ajoutés par les middlewares (utilisateur authentifié…). */
    public function definir(string $cle, mixed $valeur): void { $this->attributs[$cle] = $valeur; }
    public function attribut(string $cle, mixed $defaut = null): mixed { return $this->attributs[$cle] ?? $defaut; }

    /** Utilisateur authentifié : ['role' => ..., 'id' => ..., 'nom' => ...]. */
    public function utilisateur(): array
    {
        $u = $this->attribut('utilisateur');
        if (!is_array($u)) {
            throw HttpException::unauthorized();
        }
        return $u;
    }
}
