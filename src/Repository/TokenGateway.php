<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

final class TokenGateway
{
    public function __construct(private PDO $pdo) {}

    // The login needs the users table, so this gateway hands out a UserGateway
    public function users(): UserGateway
    {
        return new UserGateway($this->pdo);
    }

    public function create(int $userId, string $tokenHash, string $createdAt, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO api_tokens (user_id, token_hash, created_at, expires_at)
             VALUES (:user_id, :token_hash, :created_at, :expires_at)'
        );
        $stmt->execute([
            'user_id'    => $userId,
            'token_hash' => $tokenHash,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
        ]);
    }

    // Returns the user id if the token exists, has not expired and its user is still active
    public function findUserId(string $tokenHash, string $now): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.user_id
             FROM api_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = :token_hash AND t.expires_at > :now AND u.is_active = 1'
        );
        $stmt->execute(['token_hash' => $tokenHash, 'now' => $now]);

        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function delete(string $tokenHash): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM api_tokens WHERE token_hash = :token_hash');
        $stmt->execute(['token_hash' => $tokenHash]);
    }

    public function deleteExpired(string $now): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM api_tokens WHERE expires_at <= :now');
        $stmt->execute(['now' => $now]);
    }
}