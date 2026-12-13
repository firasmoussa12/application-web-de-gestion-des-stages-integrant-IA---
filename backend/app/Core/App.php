<?php

declare(strict_types=1);

namespace App\Core;

use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Middlewares\RateLimitMiddleware;
use App\Middlewares\RoleMiddleware;
use App\Middlewares\StagiaireAccessMiddleware;
use App\Services\Journal;
use PDOException;
use Throwable;

/**
 * Noyau de l'API : configuration, en-têtes de sécurité, CORS restrictif,
 * routage, et conversion de toute exception en réponse JSON standard
 * (aucun détail technique n'est exposé au client).
 */
final class App
{
    public const MIDDLEWARES = [
        'auth' => AuthMiddleware::class,
        'role' => RoleMiddleware::class,
        'csrf' => CsrfMiddleware::class,
        'limite' => RateLimitMiddleware::class,
        'acces.stagiaire' => StagiaireAccessMiddleware::class,
    ];

    private Router $router;

    public function __construct(private string $base)
    {
        Env::charger($base . '/.env');
        Config::charger($base . '/config');
        ini_set('display_errors', '0');
        $this->router = new Router(self::MIDDLEWARES);
        (require $base . '/routes/api.php')($this->router);
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function traiter(Request $requete): Response
    {
        Journal::$ip = $requete->ip();
        $origine = (string)($requete->entete('Origin') ?? '');
        $origineAutorisee = $this->origineAutorisee($origine);

        if ($requete->methode() === 'OPTIONS') {
            return $this->cors(Response::erreur($origineAutorisee ? 204 : 403, ''), $origine, $origineAutorisee);
        }
        // Une écriture venant d'un site non autorisé est refusée (défense CSRF en profondeur)
        if ($requete->estEcriture() && $origine !== '' && !$origineAutorisee) {
            return $this->cors(Response::erreur(403, 'Origine non autorisée.'), $origine, false);
        }

        try {
            $reponse = $this->router->dispatch($requete);
        } catch (Throwable $e) {
            $reponse = self::depuisException($e);
        }
        return $this->cors($reponse, $origine, $origineAutorisee);
    }

    public static function depuisException(Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            return Response::erreur($e->statut, $e->getMessage(), $e->details, $e->entetes);
        }
        $code = 500;
        $message = 'Une erreur interne est survenue. Merci de réessayer.';
        if ($e instanceof PDOException) {
            $mysql = (int)($e->errorInfo[1] ?? 0);
            [$code, $message] = match ($mysql) {
                1062 => [409, 'Cet enregistrement existe déjà.'],
                1451 => [409, 'Impossible : cet élément est encore utilisé par d\'autres données.'],
                1452 => [422, 'Référence invalide (élément lié introuvable).'],
                1146, 1054 => [500, 'Structure de la base incomplète : exécutez les migrations (php bin/migrate.php).'],
                1265, 1366, 1406 => [422, 'Une valeur envoyée est invalide ou trop longue.'],
                default => [500, $message],
            };
        }
        Logger::erreur(get_class($e) . ' : ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        return Response::erreur($code, $message);
    }

    private function origineAutorisee(string $origine): bool
    {
        if ($origine === '') {
            return false;
        }
        if (in_array($origine, (array)Config::get('cors.allowed_origins', []), true)) {
            return true;
        }
        return (bool)Config::get('cors.allow_localhost_any_port')
            && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d{1,5})?$#', $origine) === 1;
    }

    private function cors(Response $r, string $origine, bool $autorisee): Response
    {
        if ($autorisee) {
            $r->avecEntete('Access-Control-Allow-Origin', $origine)
                ->avecEntete('Access-Control-Allow-Credentials', 'true')
                ->avecEntete('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
                ->avecEntete('Access-Control-Allow-Headers', 'Content-Type, X-CSRF-Token')
                ->avecEntete('Access-Control-Expose-Headers', 'Content-Disposition')
                ->avecEntete('Access-Control-Max-Age', '600');
        }
        return $r->avecEntete('Vary', 'Origin');
    }

    /** En-têtes de sécurité communs (avant tout envoi). */
    public static function entetesSecurite(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store');
        header('Cross-Origin-Opener-Policy: same-origin');
        header_remove('X-Powered-By');
        if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
