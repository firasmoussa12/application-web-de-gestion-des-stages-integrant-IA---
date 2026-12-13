<?php

declare(strict_types=1);

namespace App\Services;

/** Hachage des mots de passe (Argon2id si disponible, sinon bcrypt). */
final class PasswordService
{
    public static function algo(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public static function hacher(string $mdp): string
    {
        $hash = password_hash($mdp, self::algo());
        return is_string($hash) ? $hash : password_hash($mdp, PASSWORD_DEFAULT);
    }

    /**
     * Vérifie un mot de passe ; un ancien mot de passe stocké en clair est accepté
     * une seule fois puis immédiatement remplacé par un hachage ($rehacher).
     */
    public static function verifier(string $saisi, ?string $stocke, callable $rehacher): bool
    {
        if ($stocke === null || $stocke === '') {
            return false;
        }
        $info = password_get_info($stocke);
        if (!empty($info['algo'])) {
            if (!password_verify($saisi, $stocke)) {
                return false;
            }
            if (password_needs_rehash($stocke, self::algo())) {
                $rehacher(self::hacher($saisi));
            }
            return true;
        }
        if (!hash_equals($stocke, $saisi)) {
            return false;
        }
        $rehacher(self::hacher($saisi));
        return true;
    }
}
