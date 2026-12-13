<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;

/**
 * Questions de sécurité (récupération du mot de passe sans serveur d'emails),
 * pour les stagiaires et les encadreurs. Réponses normalisées puis HACHÉES.
 */
final class QuestionSecuriteService
{
    public const QUESTIONS = [
        'Quel est le nom de votre premier animal de compagnie ?',
        'Dans quelle ville êtes-vous né(e) ?',
        'Quel est le nom de votre école primaire ?',
        'Quel est le prénom de votre meilleur(e) ami(e) d\'enfance ?',
        'Quel est votre plat préféré ?',
        'Quel est le métier de rêve que vous aviez enfant ?',
    ];

    public const MAX_ESSAIS = 5;

    public static function normaliser(string $reponse): string
    {
        $txt = mb_strtolower(trim($reponse), 'UTF-8');
        if (class_exists('Normalizer')) {
            $d = \Normalizer::normalize($txt, \Normalizer::FORM_D);
            if (is_string($d)) {
                $txt = preg_replace('/\p{Mn}+/u', '', $d) ?? $txt;
            }
        }
        return preg_replace('/\s+/u', ' ', $txt) ?? $txt;
    }

    /** @return array{0: string, 1: string} [question, hachage de la réponse] */
    public static function lire(mixed $question, mixed $reponse): array
    {
        if (!is_string($question) || !in_array($question, self::QUESTIONS, true)) {
            throw HttpException::unprocessable('Merci de choisir une question de sécurité dans la liste.', ['question' => 'Question invalide.']);
        }
        if (!is_string($reponse)) {
            throw HttpException::unprocessable('Merci de saisir la réponse à la question de sécurité.', ['reponse' => 'Réponse obligatoire.']);
        }
        $n = self::normaliser($reponse);
        if (mb_strlen($n) < 2 || mb_strlen($n) > 100) {
            throw HttpException::unprocessable('La réponse doit contenir entre 2 et 100 caractères.', ['reponse' => 'Longueur invalide.']);
        }
        return [$question, PasswordService::hacher($n)];
    }

    public static function enregistrer(string $role, int $id, string $question, string $hash): void
    {
        $sql = $role === 'encadreur'
            ? 'INSERT INTO questions_securite_encadreurs (encadreur_id, question, reponse_hash) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE question = VALUES(question), reponse_hash = VALUES(reponse_hash)'
            : 'INSERT INTO questions_securite (stagiaire_id, question, reponse_hash) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE question = VALUES(question), reponse_hash = VALUES(reponse_hash)';
        Database::connexion()->prepare($sql)->execute([$id, $question, $hash]);
    }

    public static function questionDe(string $role, int $id): ?string
    {
        $sql = $role === 'encadreur'
            ? 'SELECT question FROM questions_securite_encadreurs WHERE encadreur_id = ?'
            : 'SELECT question FROM questions_securite WHERE stagiaire_id = ?';
        $stmt = Database::connexion()->prepare($sql);
        $stmt->execute([$id]);
        $q = $stmt->fetchColumn();
        return is_string($q) ? $q : null;
    }

    /** Compte (stagiaire ou encadreur) associé à l'email, avec sa question. */
    public static function compte(string $email): ?array
    {
        $pdo = Database::connexion();
        $stmt = $pdo->prepare(
            "SELECT 'stagiaire' AS role, s.id, q.question, q.reponse_hash
             FROM stagiaires s JOIN questions_securite q ON q.stagiaire_id = s.id WHERE s.email = ? LIMIT 1"
        );
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
        $stmt = $pdo->prepare(
            "SELECT 'encadreur' AS role, e.id, q.question, q.reponse_hash
             FROM encadreurs e JOIN questions_securite_encadreurs q ON q.encadreur_id = e.id
             WHERE e.email = ? AND e.password IS NOT NULL LIMIT 1"
        );
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    /** Question « leurre » stable pour un email inconnu (pas d'énumération des comptes). */
    public static function leurre(string $email): string
    {
        $i = hexdec(substr(hash_hmac('sha256', $email, (string)Config::get('database.name') . '|questions'), 0, 6)) % count(self::QUESTIONS);
        return self::QUESTIONS[$i];
    }
}
