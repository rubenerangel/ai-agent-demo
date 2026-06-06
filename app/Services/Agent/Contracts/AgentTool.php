<?php

namespace App\Services\Agent\Contracts;

use App\Services\Agent\ScenarioContext;

interface AgentTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON schema for the tool input */
    public function inputSchema(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(array $input, ScenarioContext $context): array;
}
