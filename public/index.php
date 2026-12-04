<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap_env.php';

use App\Support\Container;
use App\Support\Dispatch;
use App\Support\Router;
use App\Support\Session;

// Must run before any output and before anything reads $_SESSION
Session::start();

try {
    $container = new Container();
    $pdo       = $container->db_conn();
} catch (PDOException $e) {
    error_log('Erro de ligação à base de dados: ' . $e->getMessage());
    http_response_code(500);
    exit('Erro interno. Tente novamente mais tarde.');
}

// Removes the base folder on the UA server. Locally $base is empty.
$script = $_SERVER['SCRIPT_NAME'];
$base   = str_ends_with($script, '/index.php') ? rtrim(dirname($script), '/') : '';
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$method = $_SERVER['REQUEST_METHOD'];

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