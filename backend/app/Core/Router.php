<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Routeur REST : associe (méthode, motif) à [Contrôleur, méthode] et à une
 * pile de middlewares nommés (ex. ['auth', 'role:admin', 'csrf']).
 * Les segments {param} acceptent des entiers ; {param:slug} des [a-z0-9_-].
 */
final class Router
{
    /** @var array<int, array{methode: string, regex: string, params: string[], action: array, middlewares: string[]}> */
    private array $routes = [];
    private array $pileGroupe = [];
    private string $prefixe = '';

    public function __construct(private array $middlewaresDisponibles)
    {
    }

    public function get(string $motif, array $action, array $mw = []): void { $this->ajouter('GET', $motif, $action, $mw); }
    public function post(string $motif, array $action, array $mw = []): void { $this->ajouter('POST', $motif, $action, $mw); }
    public function put(string $motif, array $action, array $mw = []): void { $this->ajouter('PUT', $motif, $action, $mw); }
    public function patch(string $motif, array $action, array $mw = []): void { $this->ajouter('PATCH', $motif, $action, $mw); }
    public function delete(string $motif, array $action, array $mw = []): void { $this->ajouter('DELETE', $motif, $action, $mw); }

    /** Groupe de routes partageant un préfixe et des middlewares. */
    public function groupe(string $prefixe, array $middlewares, callable $definition): void
    {
        $ancienPrefixe = $this->prefixe;
        $this->pileGroupe[] = $middlewares;
        $this->prefixe .= $prefixe;
        $definition($this);
        $this->prefixe = $ancienPrefixe;
        array_pop($this->pileGroupe);
    }

    private function ajouter(string $methode, string $motif, array $action, array $mw): void
    {
        $motif = '/' . trim($this->prefixe . $motif, '/');
        $params = [];
        $regex = preg_replace_callback('#\{([a-zA-Z]+)(?::(slug))?\}#', function (array $m) use (&$params) {
            $params[] = $m[1];
            return ($m[2] ?? '') === 'slug' ? '([a-z0-9_\-]+)' : '([0-9]+)';
        }, $motif);
        $this->routes[] = [
            'methode' => $methode,
            'regex' => '#^' . $regex . '$#',
            'params' => $params,
            'action' => $action,
            'middlewares' => array_merge(...array_values($this->pileGroupe ?: [[]]), ...[$mw]),
        ];
    }

    public function routes(): array
    {
        return $this->routes;
    }

    public function dispatch(Request $requete): Response
    {
        $methodesAutorisees = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $requete->chemin(), $m)) {
                continue;
            }
            if ($route['methode'] !== $requete->methode()) {
                $methodesAutorisees[] = $route['methode'];
                continue;
            }
            array_shift($m);
            $requete->definirParams(array_combine($route['params'], $m) ?: []);
            return $this->executer($route, $requete);
        }
        if ($methodesAutorisees !== []) {
            return Response::erreur(405, 'Méthode non autorisée pour cette ressource.', [], ['Allow' => implode(', ', array_unique($methodesAutorisees))]);
        }
        return Response::erreur(404, 'Ressource introuvable : ' . $requete->methode() . ' /api' . $requete->chemin());
    }

    private function executer(array $route, Request $requete): Response
    {
        [$classe, $methode] = $route['action'];
        $coeur = function (Request $r) use ($classe, $methode): Response {
            $controleur = new $classe();
            return $controleur->$methode($r);
        };

        // Construction de la chaîne : le premier middleware déclaré s'exécute en premier
        $suivant = $coeur;
        foreach (array_reverse($route['middlewares']) as $declaration) {
            [$nom, $arguments] = array_pad(explode(':', $declaration, 2), 2, '');
            $classeMw = $this->middlewaresDisponibles[$nom] ?? null;
            if ($classeMw === null) {
                throw new \LogicException("Middleware inconnu : $nom");
            }
            $args = $arguments === '' ? [] : explode(',', $arguments);
            $courant = $suivant;
            $suivant = static fn(Request $r): Response => (new $classeMw())->handle($r, $courant, ...$args);
        }
        return $suivant($requete);
    }
}
