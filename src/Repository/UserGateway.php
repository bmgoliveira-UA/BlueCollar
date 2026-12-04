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

    public function setActive(int $id, bool $active): int
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute(['active' => (int) $active, 'id' => $id]);

        return $stmt->rowCount();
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