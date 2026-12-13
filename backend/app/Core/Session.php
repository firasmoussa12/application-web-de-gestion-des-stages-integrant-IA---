<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session PHP sécurisée : cookie HttpOnly + SameSite, mode strict,
 * expiration par inactivité et durée maximale, régénération de
 * l'identifiant à la connexion (anti-fixation), jeton CSRF.
 */
final class Session
{
    private static bool $simulee = false;

    /** Tests en ligne de commande : session en mémoire. */
    public static function simuler(): void
    {
        self::$simulee = true;
        $_SESSION = $_SESSION ?? [];
    }

    public static function demarrer(): void
    {
        if (self::$simulee || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string)(int)Config::get('session.absolute_timeout', 28800));

        session_name((string)Config::get('session.name', 'GSSESSID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::verifierExpiration();
    }

    private static function verifierExpiration(): void
    {
        if (empty($_SESSION['auth'])) {
            return;
        }
        $maintenant = time();
        $inactif = $maintenant - (int)($_SESSION['auth']['derniere_activite'] ?? 0);
        $age = $maintenant - (int)($_SESSION['auth']['connecte_le'] ?? 0);
        if ($inactif > (int)Config::get('session.idle_timeout', 1800) || $age > (int)Config::get('session.absolute_timeout', 28800)) {
            self::detruire();
            self::demarrer();
            $_SESSION['expiree'] = true;
            return;
        }
        $_SESSION['auth']['derniere_activite'] = $maintenant;
    }

    /** Aucune session n'est créée pour un visiteur anonyme sans cookie. */
    public static function existe(): bool
    {
        return self::$simulee || session_status() === PHP_SESSION_ACTIVE
            || !empty($_COOKIE[(string)Config::get('session.name', 'GSSESSID')]);
    }

    public static function ouvrir(string $role, int $id, string $nom): string
    {
        self::demarrer();
        if (!self::$simulee) {
            session_regenerate_id(true);
        }
        $_SESSION['auth'] = [
            'role' => $role,
            'id' => $id,
            'nom' => $nom,
            'connecte_le' => time(),
            'derniere_activite' => time(),
        ];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        unset($_SESSION['expiree']);
        return $_SESSION['csrf'];
    }

    public static function utilisateur(): ?array
    {
        if (!self::existe()) {
            return null;
        }
        self::demarrer();
        return $_SESSION['auth'] ?? null;
    }

    public static function renommer(string $nom): void
    {
        if (isset($_SESSION['auth'])) {
            $_SESSION['auth']['nom'] = $nom;
        }
    }

    public static function csrf(): ?string
    {
        if (!self::existe()) {
            return null;
        }
        self::demarrer();
        return $_SESSION['csrf'] ?? null;
    }

    public static function expiree(): bool
    {
        return !empty($_SESSION['expiree']);
    }

    public static function detruire(): void
    {
        if (self::$simulee) {
            $_SESSION = [];
            return;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'secure' => $p['secure'],
            'httponly' => true,
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
        session_destroy();
    }
}
