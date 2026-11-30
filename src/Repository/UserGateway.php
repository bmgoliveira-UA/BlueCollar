<?php

namespace App\Repository;

use App\Support\Database;
use PDO;

class UserGateway {
     private PDO $conn;

    //connection to Database
    public function __construct(Database $db_conn)
    {
        $this->conn = $db_conn->databaseConnection();
    }

    public function getAll():array {
        return [];
    }

    public function create(array $data): string {
        return '';
    }

    public function get(string $id): array | false {
        return false;
    }

    public function update(string $id): string {
        return '';
    }

    public function delete(array $id): string {
        return '';
    }
}