<?php
declare(strict_types=1);

namespace App\Repository;

use App\Models\User;
use PDO;

final class UserGateway
{
    // Explicit column list, so a new column in the table never changes these results
    private const COLUMNS = 'id, name, email, role, is_active, nif, legal_name,
                             address, postal_code, city, country, created_at, updated_at';

    public function __construct(private PDO $pdo) {}

    /** @return User[] */
    public function getAll(): array
    {
        $stmt = $this->pdo->query('SELECT ' . self::COLUMNS . ' FROM users ORDER BY id');

        return array_map(fn(array $row) => $this->hydrate($row), $stmt->fetchAll());
    }

    public function find(int $id): ?User
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    // Login only: the hash is read here and nowhere else
    public function findCredentialsByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash, is_active FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    // Login limit: failed logins in the current window and when that window started
    public function loginFailures(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT failed_logins, first_failed_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? [0, null] : [(int) $row['failed_logins'], $row['first_failed_at']];
    }

    // One statement, so two failures at the same time are both counted. A window older than
    // $windowStart is over: this failure starts a new one. updated_at = updated_at keeps
    // the column from changing: a wrong password is not a change to the account.
    public function recordLoginFailure(int $id, string $now, string $windowStart): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET failed_logins   = IF(first_failed_at IS NULL OR first_failed_at <= :start_a, 1, failed_logins + 1),
                 first_failed_at = IF(first_failed_at IS NULL OR first_failed_at <= :start_b, :now, first_failed_at),
                 updated_at      = updated_at
             WHERE id = :id'
        );
        $stmt->execute(['start_a' => $windowStart, 'start_b' => $windowStart, 'now' => $now, 'id' => $id]);
    }

    public function clearLoginFailures(int $id): void
    {
        // Only touches the row when there is something to clear, so a normal login writes nothing
        $stmt = $this->pdo->prepare(
            'UPDATE users SET failed_logins = 0, first_failed_at = NULL, updated_at = updated_at
             WHERE id = :id AND (failed_logins <> 0 OR first_failed_at IS NOT NULL)'
        );
        $stmt->execute(['id' => $id]);
    }

    public function findIdByEmail(string $email): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function create(string $name, string $email, string $passwordHash, string $role): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role)
             VALUES (:name, :email, :hash, :role)'
        );
        $stmt->execute([
            'name'  => $name,
            'email' => $email,
            'hash'  => $passwordHash,
            'role'  => $role,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // Full update: the service merges the current values with the new ones first
    public function update(int $id, array $v): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET name = :name, email = :email, nif = :nif, legal_name = :legal_name,
                 address = :address, postal_code = :postal_code, city = :city
             WHERE id = :id'
        );
        $stmt->execute([
            'id'          => $id,
            'name'        => $v['name'],
            'email'       => $v['email'],
            'nif'         => $v['nif'],
            'legal_name'  => $v['legal_name'],
            'address'     => $v['address'],
            'postal_code' => $v['postal_code'],
            'city'        => $v['city'],
        ]);

        return $stmt->rowCount();
    }

    // Deactivating also ends every session of the user, so an old token does not come back to life
    // if the account is activated again. Both statements go together or not at all.
    public function setActive(int $id, bool $active): int
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
            $stmt->execute(['active' => (int) $active, 'id' => $id]);
            $changed = $stmt->rowCount();

            if (!$active) {
                $tokens = $this->pdo->prepare('DELETE FROM api_tokens WHERE user_id = :id');
                $tokens->execute(['id' => $id]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $changed;
    }

    // Column names are snake_case, model properties are camelCase: this is the mapping
    private function hydrate(array $row): User
    {
        return new User(
            (int) $row['id'],
            $row['name'],
            $row['email'],
            $row['role'],
            (bool) $row['is_active'],
            $row['nif'],
            $row['legal_name'],
            $row['address'],
            $row['postal_code'],
            $row['city'],
            $row['country'],
            $row['created_at'],
            $row['updated_at'],
        );
    }
}