<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\Contracts\AgentTool;
use App\Services\Agent\ScenarioContext;

class IssueRefundTool implements AgentTool
{
    public function name(): string
    {
        return 'emitir_reembolso';
    }

    public function description(): string
    {
        return 'Emite un reembolso al usuario por el monto indicado. Úsalo SOLO cuando la política autoriza el reembolso.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'description' => 'ID del usuario'],
                'monto'   => ['type' => 'string', 'description' => 'Monto a reembolsar, p.ej. "50.00"'],
            ],
            'required'   => ['user_id', 'monto'],
        ];
    }

    public function execute(array $input, ScenarioContext $context): array
    {
        return $context->fixtureFor($this->name());
    }
}
