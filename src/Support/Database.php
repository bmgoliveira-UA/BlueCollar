<?php
declare(strict_types=1);

namespace App\Support;

use PDO;

class Database {

    private PDO $pdo;

    public function __construct(
        private string $db_host,
        private string $db_name,
        private string $db_user,
        private string $db_password
    )
    {
        $dsn = "mysql:host={$this->db_host};dbname={$this->db_name};charset=utf8mb4";

        //Estabelece ligação à base de dados e define atributos!
        $this->pdo = new PDO($dsn, $this->db_user, $this->db_password,[
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, //PDO resolução de erros
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, //devolve array indexado por coluna
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false
            ]); 
    }

    public function databaseConnection(): PDO {
        return $this->pdo;
    }
}