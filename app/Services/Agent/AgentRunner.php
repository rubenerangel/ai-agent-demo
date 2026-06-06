<?php

namespace App\Services\Agent;

use App\Services\AnthropicService;
use Illuminate\Support\Collection;

class AgentRunner
{
    private const MAX_ITERATIONS = 6;

    public function __construct(
        private readonly AnthropicService $anthropic,
        private readonly ToolRegistry $registry,
    ) {}

    public function run(string $systemPrompt, string $objective, ScenarioContext $context): AgentTrace
    {
        $trace    = new AgentTrace($objective);
        $messages = [['role' => 'user', 'content' => $objective]];
        $tools    = $this->registry->toAnthropicPayload();

        for ($i = 0; $i < self::MAX_ITERATIONS; $i++) {
            $response   = $this->anthropic->chatWithTools($systemPrompt, $messages, $tools);
            $content    = $response['content'] ?? [];
            $stopReason = $response['stop_reason'] ?? 'end_turn';

            if ($stopReason !== 'tool_use') {
                $trace->finalize($this->textFrom($content));

                return $trace;
            }

            $toolResults = [];

            foreach ($content as $block) {
                $type = $block['type'] ?? null;

                if ($type === 'text' && trim($block['text'] ?? '') !== '') {
                    $trace->addThinking($block['text']);
                }

                if ($type === 'tool_use') {
                    $name  = $block['name'];
                    $input = $block['input'] ?? [];

                    $trace->addToolCall($name, $input);
                    $output = $this->registry->get($name)->execute($input, $context);
                    $trace->addToolResult($name, $output);

                    $toolResults[] = [
                        'type'        => 'tool_result',
                        'tool_use_id' => $block['id'],
                        'content'     => json_encode($output, JSON_UNESCAPED_UNICODE),
                    ];
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $content];
            $messages[] = ['role' => 'user', 'content' => $toolResults];
        }

        $trace->markIncomplete();

        return $trace;
    }

    /** @param array<int, array<string, mixed>> $content */
    private function textFrom(array $content): string
    {
        return (new Collection($content))
            ->where('type', 'text')
            ->pluck('text')
            ->filter()
            ->join(' ');
    }
}
