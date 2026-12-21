<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Support\View;

// Páginas de entrada (sem sessão). Só entregam o HTML: os dados e as ações vêm da API, por JavaScript.
final class AuthController
{
    // GET /login
    public function showLogin(): void
    {
        View::render('auth/login', ['scripts' => ['/js/api.js', '/js/login.js']]);
    }

    // GET /register
    public function showRegister(): void
    {
        View::render('auth/register', ['scripts' => ['/js/api.js', '/js/register.js']]);
    }
}