<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Repository\UserGateway;
use App\Support\Router;
use PDO;

// public/index.php calls this function and passes the router and the connection
return function (Router $router, PDO $pdo): void {
    $auth = new AuthController(new UserGateway($pdo));

    $router->get('/login', fn() => $auth->showLogin());
    $router->post('/login', fn() => $auth->login());
    $router->get('/home', fn() => $auth->home());
    $router->post('/logout', fn() => $auth->logout());

    // Temporary diagnostic: remove it when you're done
    $router->get('/whoami', function () {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'session' => session_id(),
            'user_id' => \App\Support\Session::userId(),
        ]);
    });
};