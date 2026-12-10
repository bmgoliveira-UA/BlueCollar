<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repository\UserGateway;
use App\Services\UserService;
use App\Support\Csrf;
use App\Support\Session;
use App\Support\View;
use DomainException;
use App\Support\Url;

final class AuthController
{
    private UserService $users;

    public function __construct(UserGateway $gateway)
    {
        $this->users = new UserService($gateway);
    }

    // GET /login
    public function showLogin(): void
    {
        View::render('auth/login', ['csrf' => Csrf::token(), 'error' => null]);
    }

    // POST /login
    public function login(): void
    {
        if (!Csrf::valid($_POST['_token'] ?? null)) {
            http_response_code(403);
            exit('Pedido inválido.');
        }

        $email    = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $password = (string) ($_POST['password'] ?? '');

        if ($email === false || $password === '') {
            View::render('auth/login', ['csrf' => Csrf::token(), 'error' => 'Preencha o email e a palavra-passe.']);
            return;
        }

        try {
            $user = $this->users->authenticate($email, $password);
        } catch (DomainException $e) {
            View::render('auth/login', ['csrf' => Csrf::token(), 'error' => $e->getMessage()]);
            return;
        }

        Session::login($user->id);

        header('Location: ' . Url::to('/home'));
        exit;
    }

    // GET /home: protected page
    public function home(): void
    {
        $userId = Session::userId();

        if ($userId === null) {
            header('Location: ' . Url::to('/login'));
            exit;
        }

        View::render('home', [
            'user' => $this->users->find($userId),
            'csrf' => Csrf::token(),
        ]);
    }

    // POST /logout
    public function logout(): void
    {
        if (!Csrf::valid($_POST['_token'] ?? null)) {
            http_response_code(403);
            exit('Pedido inválido.');
        }

        Session::logout();

        header('Location: ' . Url::to('/login'));
        exit;
    }
}