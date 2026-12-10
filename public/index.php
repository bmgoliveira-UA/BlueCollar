<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap_env.php';

use App\Repository\TokenGateway;
use App\Services\TokenService;
use App\Support\Bearer;
use App\Support\Container;
use App\Support\Dispatch;
use App\Support\Router;
use App\Support\Session;
use App\Support\Url;

// A Bearer token (mobile app) replaces the session cookie
$bearer = Bearer::fromRequest();

// Must run before any output and before anything reads $_SESSION
if ($bearer === null) {
    Session::start();
}

try {
    $container = new Container();
    $pdo       = $container->db_conn();

    if ($bearer !== null) {
        $userId = (new TokenService(new TokenGateway($pdo)))->userIdFor($bearer);

        if ($userId === null) {
            http_response_code(401);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'INVALID_TOKEN']);
            exit;
        }

        Session::actAs($userId);
    }
} catch (PDOException $e) {
    error_log('Erro de ligação à base de dados: ' . $e->getMessage());
    http_response_code(500);
    exit('Erro interno. Tente novamente mais tarde.');
}

// Removes the base folder on the UA server. Locally $base is empty.
$script = $_SERVER['SCRIPT_NAME'];
$base   = '';
// With the IIS URL Rewrite the original URL comes in HTTP_X_ORIGINAL_URL
$uri    = $_SERVER['HTTP_X_ORIGINAL_URL'] ?? $_SERVER['REQUEST_URI'];
$path   = parse_url($uri, PHP_URL_PATH) ?? '/';
$method = $_SERVER['REQUEST_METHOD'];

if (str_ends_with($script, '/index.php')) {
    $dir  = rtrim(dirname($script), '/');                               // …/blue-collar/public
    $base = str_ends_with($dir, '/public') ? substr($dir, 0, -7) : $dir; // …/blue-collar
}

Url::setBase($base);

if ($base !== '' && str_starts_with($path, $base . '/')) {
    $path = substr($path, strlen($base));
}
$path = rtrim($path, '/') ?: '/';

// Fixed pages first (login, home), then resources (/user, /booking, ...).
// web.php returns a function, and this line calls it with the router and the connection.
$router = new Router();
(require __DIR__ . '/../routes/web.php')($router, $pdo);

try {
    if (!$router->handle($method, $path)) {
        (new Dispatch($pdo))->run($method, $path);
    }
} catch (JsonException) {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'INVALID_JSON']);
} catch (PDOException $e) {
    error_log('Erro na base de dados: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'INTERNAL_ERROR']);
}