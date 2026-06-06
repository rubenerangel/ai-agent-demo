<?php

namespace App\Services\Agent;

use App\Services\Agent\Contracts\AgentTool;
use InvalidArgumentException;

class ToolRegistry
{
    /** @var array<string, AgentTool> */
    private array $tools = [];

    /** @param iterable<AgentTool> $tools */
    public function __construct(iterable $tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): AgentTool
    {
        if (! isset($this->tools[$name])) {
            throw new InvalidArgumentException("Unknown tool: {$name}");
        }

        return $this->tools[$name];
    }

    /** @return array<int, array<string, mixed>> */
    public function toAnthropicPayload(): array
    {
        return array_values(array_map(static fn (AgentTool $tool): array => [
            'name'         => $tool->name(),
            'description'  => $tool->description(),
            'input_schema' => $tool->inputSchema(),
        ], $this->tools));
    }
}
