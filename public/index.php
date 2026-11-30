<?php
declare (strict_types = 1);

require __DIR__  .'/../src/bootstrap_env.php';

use App\Controllers\TemplateController;
use App\Repository\TemplateGateway;

use App\Support\Container;
use App\Support\Dispatch;


header("Content-type: application/json; charset=UTF-8");

//Conectar à base de dados
try{
    $container = new Container();
    $db_conn = $container->db_conn();
    echo'Connectado à Base de Dados!';
} catch (PDOException $e) {
    error_log("Erro de ligaçao à Base de Dados: " . $e->getMessage());
    http_response_code(505);
    exit('\n Erro no Interno! \n');
}


$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$dispatch = new Dispatch($db_conn);
$dispatch -> run($_SERVER["REQUEST_METHOD"], $path);