<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\Contracts\AgentTool;
use App\Services\Agent\ScenarioContext;

class CheckPaymentHistoryTool implements AgentTool
{
    public function name(): string
    {
        return 'verificar_historial_pagos';
    }

    public function description(): string
    {
        return 'Verifica el historial de pagos de un usuario y devuelve el monto pagado y la moneda de la compra en disputa.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'description' => 'ID del usuario'],
            ],
            'required'   => ['user_id'],
        ];
    }

    public function execute(array $input, ScenarioContext $context): array
    {
        return $context->fixtureFor($this->name());
    }
}
