<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\PageController;
use App\Controllers\PageSessionController;
use App\Support\Router;

// public/index.php calls this function and passes the router and the connection.
// Estas rotas são páginas. Não usar nomes que são da API (/booking, /user, /professional,
// /timeslot, /availability, /trade, /quote, /agent): o router das páginas é verificado antes da API.
return function (Router $router, \PDO $pdo): void {
    $auth    = new AuthController();
    $pages   = new PageController($pdo);
    $session = new PageSessionController($pdo);

    $router->get('/login', fn() => $auth->showLogin());
    $router->get('/register', fn() => $auth->showRegister());
    $router->get('/home', fn() => $pages->showHome());
    $router->get('/explore', fn() => $pages->showExplore());
    $router->get('/book', fn() => $pages->showBook());
    $router->get('/bookings', fn() => $pages->showBookings());
    $router->get('/chat', fn() => $pages->showChat());
    $router->get('/schedule', fn() => $pages->showSchedule());
    $router->get('/profile', fn() => $pages->showProfile());
    $router->get('/admin', fn() => $pages->showAdmin());
    $router->get('/admin/trades', fn() => $pages->showAdminTrades());

    // Cookie da página (ver PageSessionController)
    $router->post('/session', fn() => $session->store());
    $router->post('/session/end', fn() => $session->destroy());
};