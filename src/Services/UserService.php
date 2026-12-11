<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repository\UserGateway;
use DomainException;
use PDOException;

final class UserService
{
    public function __construct(private UserGateway $users) {}

    // Login rule: same message for every failure, so accounts can't be discovered
    public function authenticate(string $email, string $password): User
    {
        $row = $this->users->findCredentialsByEmail($email);

        if ($row === null
            || !(bool) $row['is_active']
            || !password_verify($password, $row['password_hash'])
        ) {
            throw new DomainException('Email ou palavra-passe incorretos.');
        }

        return $this->get((int) $row['id']);
    }

    /** @return User[] */
    public function listAll(): array
    {
        // Administrators only: UserController checks the caller before getting here
        return $this->users->getAll();
    }

    public function find(int $id): ?User
    {
        return $this->users->find($id);
    }

    // Public sign-up: always a client. The role is never taken from the request.
    public function register(string $name, string $email, string $password): User
    {
        $this->assertPasswordPolicy($password);

        if ($this->users->findIdByEmail($email) !== null) {
            throw new DomainException('Já existe uma conta com este email.');
        }

        $id = $this->users->create($name, $email, password_hash($password, PASSWORD_DEFAULT), 'cliente');

        return $this->get($id);
    }

    public function update(int $id, array $changes): User
    {
        $current = $this->get($id);

        $email = $changes['email'] ?? $current->email;
        $owner = $this->users->findIdByEmail($email);

        if ($owner !== null && $owner !== $id) {
            throw new DomainException('Esse email já está em uso.');
        }

        try {
            $this->users->update($id, [
                'name'        => $changes['name'] ?? $current->name,
                'email'       => $email,
                'nif'         => array_key_exists('nif', $changes) ? $changes['nif'] : $current->nif,
                'legal_name'  => array_key_exists('legal_name', $changes) ? $changes['legal_name'] : $current->legalName,
                'address'     => array_key_exists('address', $changes) ? $changes['address'] : $current->address,
                'postal_code' => array_key_exists('postal_code', $changes) ? $changes['postal_code'] : $current->postalCode,
                'city'        => array_key_exists('city', $changes) ? $changes['city'] : $current->city,
            ]);
        } catch (PDOException $e) {
            // 23000: the table refused the value (for example, a NIF that already exists)
            if ($e->getCode() === '23000') {
                throw new DomainException('Já existe uma conta com estes dados.');
            }

            throw $e;
        }

        return $this->get($id);
    }

    public function deactivate(int $id): void
    {
        $this->get($id); // throws if the user does not exist

        // Users are never deleted: bookings and invoices still point to them
        $this->users->setActive($id, false);
    }

    private function get(int $id): User
    {
        return $this->users->find($id)
            ?? throw new DomainException('Utilizador não encontrado.');
    }

    private function assertPasswordPolicy(string $password): void
    {
        if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            throw new DomainException('A palavra-passe tem de ter 8 caracteres, uma maiúscula e um número.');
        }
    }
}