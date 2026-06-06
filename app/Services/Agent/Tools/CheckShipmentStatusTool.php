<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\Contracts\AgentTool;
use App\Services\Agent\ScenarioContext;

class CheckShipmentStatusTool implements AgentTool
{
    public function name(): string
    {
        return 'consultar_estado_envio';
    }

    public function description(): string
    {
        return 'Consulta el estado logístico de un envío a partir de su tracking_id. Devuelve si fue entregado, quién lo firmó y su situación (entregado, robado_en_logistica, etc.).';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'tracking_id' => ['type' => 'string', 'description' => 'ID de rastreo del envío'],
            ],
            'required'   => ['tracking_id'],
        ];
    }

    public function execute(array $input, ScenarioContext $context): array
    {
        return $context->fixtureFor($this->name());
    }
}
