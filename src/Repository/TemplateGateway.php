<?php

namespace App\Repository;
use App\Models\Template;
use PDO;

class TemplateGateway {
    //connection to Database
    public function __construct(private PDO $db_conn) {

    }

    public function getAll():array {
        $sql = "SELECT * FROM crud_teste";

        $stmt = $this->db_conn->query($sql);

        $data = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
            $data[] = new Template(
                (int) $row['id'],
                $row['nome'],
                $row['email'],
                $row['idade'] === null ? null : (int) $row['idade'],
                (int) $row['ativo'],
                $row['created_at'],
            );
        }

        return $data;
    }

    public function create(array $data): string {
        $sql = "INSERT INTO crud_teste (nome, email, idade) VALUES (:nome, :email, :idade)";

        $stmt = $this->db_conn->prepare($sql);

        $stmt->bindValue(":nome", $data["nome"], PDO::PARAM_STR);
        $stmt->bindValue(":email", $data["email"], PDO::PARAM_STR);
        $stmt->bindValue(":idade", $data["idade"], $data["idade"] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);

        $stmt->execute();

        return $this->db_conn->lastInsertId();
    }

    public function get(string $id): Template | false {

    $sql = "SELECT * FROM crud_teste WHERE id = :id";

        $stmt = $this->db_conn->prepare($sql);

        $stmt->bindValue(":id", $id, PDO::PARAM_INT);

        $stmt->execute();

        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (empty($data)){
            return false;
        }

        return new Template(
                (int) $data['id'],
                $data['nome'],
                $data['email'],
                $data['idade'] === null ? null : (int) $data['idade'],
                (int) $data['ativo'],
                $data['created_at'],
            );
    }

    public function update(Template $current, array $new): int {

        $nome = $new["nome"] ?? $current->nome;
        $email = $new["email"] ?? $current->email;
        $idade = array_key_exists("idade", $new) ? $new["idade"] : $current->idade;

        $sql = "UPDATE crud_teste SET nome = :nome, email = :email, idade = :idade WHERE id = :id";

        $stmt = $this->db_conn->prepare($sql);

        $stmt->bindValue(":nome", $nome, PDO::PARAM_STR);
        $stmt->bindValue(":email", $email, PDO::PARAM_STR);
        $stmt->bindValue(":idade", $idade, $idade === null ? PDO::PARAM_NULL : PDO::PARAM_INT);

        $stmt->bindValue(":id", $new["id"] ?? $current->id, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->rowCount();
    }

    public function delete(int $id): int {
        $sql = "DELETE FROM crud_teste WHERE id = :id";

        $stmt = $this->db_conn->prepare($sql);

        $stmt->bindValue(":id", $id, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->rowCount();
    }
}