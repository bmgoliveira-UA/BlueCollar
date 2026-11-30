<?php

namespace App\Controllers;

use App\Repository\TemplateGateway;

class  TemplateController {
    public function __construct(private TemplateGateway $gateway){}

    public function processRequest(string $method, ?string $id) {
        if($id) {
            $this -> processUnitRequest($method, $id);
        } else {
            $this -> processCollectionRequest($method);
        }
    }

    private function processUnitRequest (string $method, string $id) {
        
        $unit = $this->gateway->get($id);

        if(! $unit){
            http_response_code(404);
            echo json_encode(["message" => "entry not available"]);
            return;
        }

        switch ($method) {
            case "GET":
                echo json_encode($unit);
                break;


            case "PATCH":
                $data = (array) json_decode(file_get_contents("php://input"), true);

                $errors = $this->getValidationErrors($data, false);

                if (! empty($errors)){
                    http_response_code(422);
                    echo json_encode(["errors" => $errors]);
                    break;
                }

                $rows = $this->gateway->update($unit, $data);

                echo json_encode([
                    "message" => "product $id updates!",
                    "rows" => $rows
                ]);

                break;


            case "DELETE":
                $rows = $this->gateway->delete($id);

                http_response_code(200);
                
                echo json_encode([
                    "message" => "product $id deleted!",
                    "rows" => $rows
                ]);

                break;

                
            default:
                http_response_code(405);
                header("Allow: GET, POST, PATCH, DELETE");
        }
    }   

    private function processCollectionRequest (string $method) {
        switch ($method) {
            case "GET":
                echo json_encode($this->gateway->getAll());
                break;


            case "POST":
                $data = (array) json_decode(file_get_contents('php://input'), true);

                $errors = $this->getValidationErrors($data);

                if(! empty($errors)) {
                    http_response_code(422);
                    echo json_encode(["errors" => $errors]);
                    break;
                }
                
                $id = $this->gateway->create($data);

                http_response_code(201);
                echo json_encode([
                    "mesage" => "teste_crud criado",
                    "id" => $id
                ]);

                break;

            default:
            http_response_code(405);
            header("Allow: GET, POST");
        }
    }

    private function getValidationErrors(array $data, bool $is_new = true): array
{
    $errors = [];

    // Required fields when creating a Template
    if ($is_new) {
        if (empty($data["nome"])) {
            $errors[] = "nome is required";
        }

        if (empty($data["email"])) {
            $errors[] = "email is required";
        }
    }

    // Validate nome
    if (array_key_exists("nome", $data)) {
        if (!is_string($data["nome"]) || trim($data["nome"]) === "") {
            $errors[] = "nome must be a valid string";
        }
    }

    // Validate email
    if (array_key_exists("email", $data)) {
        if (!filter_var($data["email"], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "email must be a valid email address";
        }
    }

    // Validate idade
    if (array_key_exists("idade", $data)) {
        if (
            $data["idade"] !== null &&
            filter_var($data["idade"], FILTER_VALIDATE_INT) === false
        ) {
            $errors[] = "idade must be an integer or null";
        }
    }

    return $errors;
}
}