<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Jetons à usage unique (activation d'un compte encadreur, réinitialisation
 * du mot de passe). Seule l'empreinte SHA-256 est stockée en base.
 */
final class TokenService
{
    public function creerPourStagiaire(int $stagiaireId, string $validite = '+15 minutes'): string
    {
        $pdo = Database::connexion();
        $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = ?')->execute([$stagiaireId]);
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (?, ?, ?)')
            ->execute([$stagiaireId, hash('sha256', $token), (new \DateTime($validite))->format('Y-m-d H:i:s')]);
        return $token;
    }

    public function creerPourEncadreur(int $encadreurId, string $type, string $validite): string
    {
        $pdo = Database::connexion();
        $pdo->prepare('DELETE FROM jetons_encadreurs WHERE encadreur_id = ? AND type = ?')->execute([$encadreurId, $type]);
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO jetons_encadreurs (encadreur_id, type, token_hash, expires_at) VALUES (?, ?, ?, ?)')
            ->execute([$encadreurId, $type, hash('sha256', $token), (new \DateTime($validite))->format('Y-m-d H:i:s')]);
        return $token;
    }

    /**
     * Retrouve le compte associé à un jeton valide (sans le consommer).
     * @return array{role: string, id: int, type: string}|null
     */
    public function trouver(string $token, ?string $typeEncadreur = null): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        $pdo = Database::connexion();
        if ($typeEncadreur === null || $typeEncadreur === 'reinitialisation') {
            $stmt = $pdo->prepare('SELECT user_id, expires_at FROM password_reset_tokens WHERE token = ?');
            $stmt->execute([$hash]);
            if ($r = $stmt->fetch()) {
                return strtotime((string)$r['expires_at']) >= time() ? ['role' => 'stagiaire', 'id' => (int)$r['user_id'], 'type' => 'reinitialisation'] : null;
            }
        }
        $sql = 'SELECT encadreur_id, type, expires_at FROM jetons_encadreurs WHERE token_hash = ?' . ($typeEncadreur ? ' AND type = ?' : '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute($typeEncadreur ? [$hash, $typeEncadreur] : [$hash]);
        if ($r = $stmt->fetch()) {
            return strtotime((string)$r['expires_at']) >= time() ? ['role' => 'encadreur', 'id' => (int)$r['encadreur_id'], 'type' => $r['type']] : null;
        }
        return null;
    }

    /** Invalide tous les jetons d'un compte (usage unique). */
    public function consommer(string $role, int $id): void
    {
        $pdo = Database::connexion();
        if ($role === 'stagiaire') {
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = ?')->execute([$id]);
        } else {
            $pdo->prepare('DELETE FROM jetons_encadreurs WHERE encadreur_id = ?')->execute([$id]);
        }
    }
}
