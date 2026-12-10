<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Ai\AiClientInterface;
use App\Ai\AiException;
use App\Ai\FakeAiClient;
use App\Ai\OpenAiClient;
use App\Repository\AgentGateway;
use App\Services\AgentService;
use App\Support\Request;
use App\Support\Session;
use DomainException;

final class AgentController
{
    private AgentService $agent;

    public function __construct(AgentGateway $gateway)
    {
        $this->agent = new AgentService($gateway, $this->buildClient());
    }

    public function processRequest(string $method, ?string $id): void
    {
        $actor = Session::userId();

        if ($actor === null) {
            $this->send(401, ['error' => 'UNAUTHENTICATED']);
            return;
        }

        if ($id !== null) {
            $this->send(404, ['error' => 'NOT_FOUND']);
            return;
        }

        switch ($method) {
            case 'GET':
                $this->send(200, $this->agent->history($actor));
                return;

            case 'POST':
                $data = Request::json();
                $text = is_string($data['message'] ?? null) ? trim($data['message']) : '';

                if ($text === '' || mb_strlen($text) > 1000) {
                    $this->send(422, ['errors' => ['message is required, with at most 1000 characters']]);
                    return;
                }

                // Each tool round is a separate HTTP call to the AI provider
                set_time_limit(120);

                try {
                    $this->send(200, $this->agent->send($actor, $text));
                } catch (DomainException $e) {
                    $this->send($e->getCode() === 429 ? 429 : 422, ['error' => $e->getMessage()]);
                } catch (AiException $e) {
                    $this->send(502, ['error' => 'AI_UNAVAILABLE', 'message' => $e->getMessage()]);
                }
                return;

            default:
                header('Allow: GET, POST');
                $this->send(405, ['error' => 'METHOD_NOT_ALLOWED']);
        }
    }

    private function buildClient(): AiClientInterface
    {
        $cfg = require __DIR__ . '/../../config/ai.php';

        return $cfg['driver'] === 'openai'
            ? new OpenAiClient($cfg['api_key'], $cfg['model'], $cfg['base_url'], $cfg['timeout'], $cfg['ca_bundle'])
            : new FakeAiClient();
    }

    private function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}