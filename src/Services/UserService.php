<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repository\UserGateway;
use DomainException;
use PDOException;

final class UserService
{
    // After this many failed logins in one window the account refuses every login until the window ends
    private const MAX_FAILURES = 5;
    private const WINDOW_SECONDS = 900;

    public function __construct(private UserGateway $users) {}

    // Login rule: same message for every failure, so accounts can't be discovered.
    // Throws TooManyAttemptsException while the account is locked, even for the right password:
    // otherwise the lock would not stop someone who is guessing.
    public function authenticate(string $email, string $password): User
    {
        $row = $this->users->findCredentialsByEmail($email);
        $id  = $row === null ? null : (int) $row['id'];
        $now = time();

        if ($id !== null) {
            $this->assertNotLocked($id, $now);
        }

        if ($row === null
            || !(bool) $row['is_active']
            || !password_verify($password, $row['password_hash'])
        ) {
            if ($id !== null) {
                $this->recordFailure($id, $now);
            }

            throw new DomainException('Email ou palavra-passe incorretos.');
        }

        $this->clearFailures($id);

        return $this->get($id);
    }

    // The limit is an extra protection: if the columns are missing or the database fails for this check,
    // the login goes on without it (and the error is logged) instead of locking everybody out.
    private function assertNotLocked(int $id, int $now): void
    {
        try {
            [$failures, $since] = $this->users->loginFailures($id);
        } catch (PDOException $e) {
            error_log('login limit: ' . $e->getMessage());
            return;
        }

        if ($failures < self::MAX_FAILURES || $since === null) {
            return;
        }

        $unlockAt = strtotime($since . ' UTC') + self::WINDOW_SECONDS;

        if ($unlockAt > $now) {
            throw new TooManyAttemptsException($unlockAt - $now);
        }
    }

    private function recordFailure(int $id, int $now): void
    {
        try {
            $this->users->recordLoginFailure(
                $id,
                gmdate('Y-m-d H:i:s', $now),
                gmdate('Y-m-d H:i:s', $now - self::WINDOW_SECONDS)
            );
        } catch (PDOException $e) {
            error_log('login limit: ' . $e->getMessage());
        }
    }

    private function clearFailures(int $id): void
    {
        try {
            $this->users->clearLoginFailures($id);
        } catch (PDOException $e) {
            error_log('login limit: ' . $e->getMessage());
        }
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
