<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Réponse HTTP standardisée.
 *  succès : { "succes": true,  "data": …, "message": "…" }
 *  erreur : { "succes": false, "erreur": "…", "details": { champ: message } }
 */
final class Response
{
    private ?string $fichier = null;
    private bool $supprimerApres = false;

    private function __construct(
        private int $statut,
        private mixed $contenu,
        private array $entetes = []
    ) {
    }

    public static function json(mixed $data = null, int $statut = 200, ?string $message = null): self
    {
        $corps = ['succes' => true, 'data' => $data];
        if ($message !== null) {
            $corps['message'] = $message;
        }
        return new self($statut, $corps);
    }

    public static function cree(mixed $data, ?string $message = null): self
    {
        return self::json($data, 201, $message);
    }

    public static function message(string $message, mixed $data = null): self
    {
        return self::json($data, 200, $message);
    }

    public static function erreur(int $statut, string $message, array $details = [], array $entetes = []): self
    {
        $corps = ['succes' => false, 'erreur' => $message];
        if ($details !== []) {
            $corps['details'] = $details;
        }
        return new self($statut, $corps, $entetes);
    }

    /** Envoi d'un fichier privé après contrôle d'accès (jamais d'accès direct au dossier). */
    public static function fichier(string $chemin, string $nomTelechargement, string $contentType, bool $inline = false): self
    {
        $r = new self(200, null, [
            'Content-Type' => $contentType,
            'Content-Length' => (string)filesize($chemin),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $nomTelechargement . '"; filename*=UTF-8\'\'' . rawurlencode($nomTelechargement),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $r->fichier = $chemin;
        return $r;
    }

    /** Contenu binaire généré (PDF…). */
    public static function binaire(string $contenu, string $nom, string $contentType, bool $inline = false): self
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gs');
        file_put_contents($tmp, $contenu);
        $r = self::fichier($tmp, $nom, $contentType, $inline);
        $r->supprimerApres = true;
        return $r;
    }

    public function statut(): int { return $this->statut; }
    public function contenu(): mixed { return $this->contenu; }
    public function entetes(): array { return $this->entetes; }
    public function estFichier(): bool { return $this->fichier !== null; }

    public function avecEntete(string $nom, string $valeur): self
    {
        $this->entetes[$nom] = $valeur;
        return $this;
    }

    public function envoyer(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statut);
            if ($this->fichier !== null) {
                // Le lecteur PDF intégré du navigateur ne fonctionne pas sous la CSP stricte de l'API
                header_remove('Content-Security-Policy');
                header_remove('X-Frame-Options');
                header('X-Frame-Options: SAMEORIGIN');
            } else {
                header('Content-Type: application/json; charset=UTF-8');
            }
            foreach ($this->entetes as $nom => $valeur) {
                header($nom . ': ' . $valeur);
            }
        }
        if ($this->fichier !== null) {
            readfile($this->fichier);
            if ($this->supprimerApres) {
                @unlink($this->fichier);
            }
            return;
        }
        if ($this->statut !== 204) {
            echo json_encode($this->contenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
    }
}
