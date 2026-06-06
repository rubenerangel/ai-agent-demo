<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpClient;
use RuntimeException;

class AnthropicService
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';
    private const MODEL = 'claude-haiku-4-5-20251001';
    private const MAX_TOKENS = 500;
    private const AGENT_MAX_TOKENS = 1024;

    public function __construct(private readonly HttpClient $http) {}

    /**
     * Send a chat conversation and return the assistant's text reply.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     *
     * @throws RuntimeException
     */
    public function chat(string $systemPrompt, array $messages): string
    {
        $json = $this->send([
            'model'      => self::MODEL,
            'max_tokens' => self::MAX_TOKENS,
            'system'     => $systemPrompt,
            'messages'   => $messages,
        ]);

        return collect($json['content'] ?? [])
            ->pluck('text')
            ->filter()
            ->join('');
    }

    /**
     * Send a tool-enabled conversation and return the raw decoded response
     * (content blocks + stop_reason). The static prefix (system + tools) is
     * marked for prompt caching to reduce cost/latency across the agent loop.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function chatWithTools(string $systemPrompt, array $messages, array $tools): array
    {
        if ($tools !== []) {
            $tools[array_key_last($tools)]['cache_control'] = ['type' => 'ephemeral'];
        }

        return $this->send([
            'model'      => self::MODEL,
            'max_tokens' => self::AGENT_MAX_TOKENS,
            'system'     => [
                ['type' => 'text', 'text' => $systemPrompt, 'cache_control' => ['type' => 'ephemeral']],
            ],
            'tools'      => $tools,
            'messages'   => $messages,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function send(array $payload): array
    {
        $response = $this->http
            ->withHeaders([
                'x-api-key'         => config('services.anthropic.key'),
                'anthropic-version' => self::API_VERSION,
            ])
            ->post(self::API_URL, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Anthropic API error: ' . $response->status());
        }

        return $response->json();
    }
}
