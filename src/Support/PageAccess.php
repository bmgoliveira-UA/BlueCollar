<?php
declare(strict_types=1);

namespace App\Support;

use App\Repository\TokenGateway;
use App\Services\TokenService;
use PDO;

// Quem está a pedir uma página do site.
// A API recebe o token no cabeçalho Authorization (guardado no localStorage), e o servidor das
// páginas não o recebe. Por isso guarda-se o mesmo token noutro cookie, só para as páginas:
// HttpOnly (o JavaScript não o lê) e SameSite=Strict. A API não lê este cookie.
final class PageAccess
{
    public const COOKIE = 'bc_page';

    private const TTL = 2592000; // 30 dias, igual à validade do token

    private const ADMIN_ROLE = 'administrador';

    public function __construct(private PDO $pdo) {}

    // Só 64 caracteres hexadecimais: o formato do token gerado no login
    public static function isToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    // Utilizador do cookie da página, ou null se não houver cookie válido
    public function userId(): ?int
    {
        $token = $_COOKIE[self::COOKIE] ?? null;

        return is_string($token) ? $this->userIdFor($token) : null;
    }

    // Utilizador de um token, ou null se for inválido ou tiver expirado
    public function userIdFor(string $token): ?int
    {
        if (!self::isToken($token)) {
            return null;
        }

        return (new TokenService(new TokenGateway($this->pdo)))->userIdFor($token);
    }

    // Tem perfil de profissional, em qualquer estado (pendente, aprovado ou rejeitado)
    public function isProfessional(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM professionals WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    // Administrador ativo (a mesma regra que a API usa)
    public function isAdmin(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $userId]);

        return $stmt->fetchColumn() === self::ADMIN_ROLE;
    }

    public function start(string $token): void
    {
        setcookie(self::COOKIE, $token, $this->options(time() + self::TTL));
    }

    public function end(): void
    {
        setcookie(self::COOKIE, '', $this->options(time() - 3600));
    }

    private function options(int $expires): array
    {
        return [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => !empty($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }
}