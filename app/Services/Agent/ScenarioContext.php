<?php

namespace App\Services\Agent;

class ScenarioContext
{
    /** @param array<string, array<string, mixed>> $fixtures */
    public function __construct(
        public readonly string $caseId,
        private readonly array $fixtures,
    ) {}

    /** @return array<string, mixed> */
    public function fixtureFor(string $toolName): array
    {
        return $this->fixtures[$toolName] ?? [];
    }
}
