<?php
// src/Ai/OpenAiClient.php
declare(strict_types=1);

namespace App\Ai;

use JsonException;

final class OpenAiClient implements AiClientInterface
{
    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
        private int $timeout,
        private string $caBundle = '',
    ) {}

    public function chat(array $messages, array $tools): array
    {
        if ($this->apiKey === '' || $this->model === '') {
            error_log('AI: AI_API_KEY or AI_MODEL missing in .env');
            throw new AiException('Serviço de IA não configurado.');
        }

        try {
            $body = json_encode(
                [
                    'model'            => $this->model,
                    'messages'         => $messages,
                    'tools'            => $tools,
                    'reasoning_effort' => 'none',
                ],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new AiException('Pedido inválido para o serviço de IA.');
        }

        $ch = curl_init(rtrim($this->baseUrl, '/') . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
        ]);

        if ($this->caBundle !== '') {
            if (!is_file($this->caBundle)) {
                error_log('AI: CA bundle not found at ' . $this->caBundle);
                throw new AiException('Serviço de IA não configurado.');
            }
            curl_setopt($ch, CURLOPT_CAINFO, $this->caBundle);
        }

        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false) {
            // The key is never logged
            error_log('AI curl error: ' . curl_error($ch));
            throw new AiException('Serviço de IA indisponível.');
        }

        $data = json_decode($raw, true);

        if ($status >= 400 || !is_array($data)) {
            error_log("AI http $status: " . substr($raw, 0, 500));
            throw new AiException('Serviço de IA indisponível.');
        }

        return $data['choices'][0]['message']
            ?? throw new AiException('Resposta inesperada do serviço de IA.');
    }
}
