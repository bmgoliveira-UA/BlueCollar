<?php
declare(strict_types=1);

namespace App\Services;

use App\Repository\TokenGateway;

final class TokenService
{
    private const TTL_DAYS = 30;

    private UserService $users;

    public function __construct(private TokenGateway $gateway)
    {
        $this->users = new UserService($gateway->users());
    }

    // Called by index.php on every request that carries a Bearer token
    public function userIdFor(string $token): ?int
    {
        return $this->gateway->findUserId(self::hash($token), gmdate('Y-m-d H:i:s'));
    }

    // Throws DomainException when the credentials are wrong (same check as the web login)
    // and TooManyAttemptsException when the account is locked after too many failed logins
    public function login(string $email, string $password): array
    {
        $user = $this->users->authenticate($email, $password);

        $token   = bin2hex(random_bytes(32));
        $issued  = time();
        $expires = $issued + self::TTL_DAYS * 86400;

        $this->gateway->deleteExpired(gmdate('Y-m-d H:i:s', $issued));
        $this->gateway->create(
            $user->id,
            self::hash($token),
            gmdate('Y-m-d H:i:s', $issued),
            gmdate('Y-m-d H:i:s', $expires)
        );

        return [
            'token'      => $token,
            'token_type' => 'Bearer',
            'expires_at' => gmdate('c', $expires),
            'user_id'    => $user->id,
        ];
    }

    public function revoke(string $token): void
    {
        $this->gateway->delete(self::hash($token));
    }

    // Only the hash is stored, so a leaked table does not leak usable tokens
    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}