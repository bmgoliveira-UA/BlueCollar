<?php
namespace App\Support;

use App\Support\ENV;
use PDO;

final class Container{
     public function db_conn():PDO {

        $pdo =  new Database(
            ENV::require('DB_HOST'),
            ENV::require('DB_NAME'),
            ENV::require('DB_USER'),
            ENV::require('DB_PASSWORD')
        );
            
        $db_conn = $pdo->databaseConnection();
        return $db_conn;
     }
}