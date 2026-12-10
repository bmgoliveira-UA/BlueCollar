<?php
// src/Ai/FakeAiClient.php
declare(strict_types=1);

namespace App\Ai;

// Local stand-in for OpenAI: no network, same message format
final class FakeAiClient implements AiClientInterface
{
    public function chat(array $messages, array $tools): array
    {
        // Find the last user message and the tool results after it
        $lastUser = 0;
        foreach ($messages as $i => $m) {
            if (($m['role'] ?? '') === 'user') {
                $lastUser = $i;
            }
        }

        $results = [];
        foreach (array_slice($messages, $lastUser + 1) as $m) {
            if (($m['role'] ?? '') === 'tool') {
                $results[] = json_decode($m['content'], true) ?? [];
            }
        }

        $text = (string) $messages[$lastUser]['content'];

        switch (count($results)) {
            case 0:
                return $this->call('find_professionals', []);

            case 1:
                $first = $results[0]['professionals'][0] ?? null;

                return $first === null
                    ? $this->say('(modo de teste) Não encontrei profissionais disponíveis.')
                    : $this->call('get_availability', ['professional_id' => $first['id']]);

            case 2:
                $slot = $results[1]['slots'][0] ?? null;

                return $slot === null
                    ? $this->say('(modo de teste) Este profissional não tem horários livres.')
                    : $this->call('propose_booking', ['timeslot_id' => $slot['id'], 'description' => $text]);

            default:
                return $this->say('(modo de teste) Encontrei um horário. Confirme para marcar.');
        }
    }

    private function call(string $name, array $args): array
    {
        return [
            'role'       => 'assistant',
            'content'    => null,
            'tool_calls' => [[
                'id'       => 'call_' . bin2hex(random_bytes(4)),
                'type'     => 'function',
                'function' => ['name' => $name, 'arguments' => json_encode($args, JSON_UNESCAPED_UNICODE)],
            ]],
        ];
    }

    private function say(string $text): array
    {
        return ['role' => 'assistant', 'content' => $text];
    }
}