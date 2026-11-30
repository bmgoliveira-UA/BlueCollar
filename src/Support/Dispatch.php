<?php
declare (strict_types = 1);

namespace App\Support;

use PDO;

final class Dispatch {
    public function __construct(private PDO $db_conn){}


    public function run(string $method, string $path) : void {

        $split_URL = explode("/", $path);

        $resource = $split_URL[1] ?? '';
        $id = $split_URL[2] ?? null;
        

        //Só aceita minusculas, números e hifens.
        //Este if foi feito completamente pela IA
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $resource)) {
            $this->notFound();
            return;
        }

        $fileName = ucwords($resource);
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