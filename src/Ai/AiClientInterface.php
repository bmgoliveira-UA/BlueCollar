<?php
// src/Ai/AiClientInterface.php
declare(strict_types=1);

namespace App\Ai;

interface AiClientInterface
{
    /**
     * @param array $messages OpenAI-style messages (system, user, assistant, tool)
     * @param array $tools    tool definitions
     * @return array the assistant message: ['content' => ?string, 'tool_calls' => [...]?]
     */
    public function chat(array $messages, array $tools): array;
}