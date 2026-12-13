<?php

declare(strict_types=1);

namespace App\Core;

/** Journal technique (storage/logs/app.log) — jamais renvoyé au client. */
final class Logger
{
    public static function erreur(string $message): void { self::ecrire('ERROR', $message); }
    public static function info(string $message): void { self::ecrire('INFO', $message); }
    public static function securite(string $message): void { self::ecrire('SECURITY', $message); }

    private static function ecrire(string $niveau, string $message): void
    {
        $ligne = sprintf("[%s] %s %s\n", date('Y-m-d H:i:s'), $niveau, preg_replace('/[\r\n]+/', ' ', $message));
        $dossier = (string)Config::get('app.logs_dir', '');
        if ($dossier !== '' && (is_dir($dossier) || @mkdir($dossier, 0750, true)) && is_writable($dossier)) {
            @file_put_contents($dossier . '/app.log', $ligne, FILE_APPEND | LOCK_EX);
            return;
        }
        error_log('[gestion-stages] ' . trim($ligne));
    }
}
