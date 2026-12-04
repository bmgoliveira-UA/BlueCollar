<?php
declare (strict_types = 1);

namespace App\Support;
use App\Support\Session;

Session::start();

use PDO;

final class Dispatch {
    public function __construct(private PDO $db_conn){}


    public function run(string $method, string $path): void {
    error_log("dispatch method=$method path=" . var_export($path, true));

    $split_URL = explode("/", $path);

    $resource = $split_URL[1] ?? '';
    $id = ($split_URL[2] ?? '') === '' ? null : $split_URL[2]; // '/crud-teste/' has no id

    //Check if the URL has only lower case, numbers and hifens
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $resource)) {
        $this->notFound();
        return;
    }

    // POST on an item must say what to do. Invalid JSON throws JsonException,
    // which index.php turns into a 400.
    if ($method === 'POST' && $id !== null) {
        $body = Request::json();

        if (!is_string($body['action'] ?? null) || $body['action'] === '') {
            http_response_code(422);
            echo json_encode(['error' => 'ACTION_REQUIRED']);
            return;
        }
    }

    // 'crud-teste' -> 'CrudTeste', 'template' -> 'Template'
    $fileName = str_replace(' ', '', ucwords(str_replace('-', ' ', $resource)));
    $gatewayClass = "App\\Repository\\{$fileName}Gateway";
    $controllerClass = "App\\Controllers\\{$fileName}Controller";

    if (! class_exists($controllerClass) || !class_exists($gatewayClass)){
        $this -> notFound();
        return;
    }

    $gateway = new $gatewayClass($this -> db_conn);
    $controller = new $controllerClass($gateway);

    $controller -> processRequest($method, $id);
} 


    private function notFound(): void {
        http_response_code(404);
        echo json_encode(['error' => 'NOT_FOUND']);
    }
}