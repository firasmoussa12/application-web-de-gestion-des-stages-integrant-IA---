<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use PHPMailer\PHPMailer\PHPMailer;

/** Envoi d'emails via PHPMailer (facultatif, MAIL_ENABLED=true). */
final class MailService
{
    public function actif(): bool
    {
        return (bool)Config::get('mail.enabled') && class_exists(PHPMailer::class);
    }

    /** Renvoie true si l'email est parti ; ne lève jamais d'exception. */
    public function envoyer(string $destinataire, string $nom, string $sujet, string $texte): bool
    {
        if (!$this->actif()) {
            return false;
        }
        try {
            $m = new PHPMailer(true);
            $m->isSMTP();
            $m->Host = (string)Config::get('mail.host');
            $m->Port = (int)Config::get('mail.port');
            $m->CharSet = 'UTF-8';
            if ((string)Config::get('mail.username') !== '') {
                $m->SMTPAuth = true;
                $m->Username = (string)Config::get('mail.username');
                $m->Password = (string)Config::get('mail.password');
            }
            $chiffrement = (string)Config::get('mail.encryption');
            if ($chiffrement !== '') {
                $m->SMTPSecure = $chiffrement;
            } else {
                $m->SMTPAutoTLS = false;
            }
            $m->setFrom((string)Config::get('mail.from'), (string)Config::get('mail.from_name'));
            $m->addAddress($destinataire, $nom);
            $m->Subject = $sujet;
            $m->Body = $texte;
            $m->send();
            return true;
        } catch (\Throwable $e) {
            Logger::erreur('Envoi email impossible : ' . $e->getMessage());
            return false;
        }
    }
}
