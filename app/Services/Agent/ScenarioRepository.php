<?php

namespace App\Services\Agent;

use InvalidArgumentException;

class ScenarioRepository
{
    private const SCENARIOS = [
        'A' => [
            'objective' => [
                'es' => 'Resolver el caso #9923 del cliente con user_id 9923 y tracking_id "ML-77-9923": reporta que su paquete nunca llegó y solicita un reembolso. Investiga con tus herramientas y resuélvelo según las políticas de la empresa.',
                'en' => 'Resolve case #9923 for the customer with user_id 9923 and tracking_id "ML-77-9923": they report their package never arrived and request a refund. Investigate with your tools and resolve it according to company policy.',
            ],
            'fixtures' => [
                'consultar_estado_envio'    => ['tracking_id' => 'ML-77-9923', 'estado' => 'robado_en_logistica', 'entregado' => false],
                'verificar_historial_pagos' => ['user_id' => 9923, 'pagado' => '50.00', 'moneda' => 'USD'],
                'emitir_reembolso'          => ['status' => 'ok', 'ref' => 'RFND-9923', 'monto' => '50.00'],
            ],
        ],
        'B' => [
            'objective' => [
                'es' => 'Resolver el caso #7710 del cliente con user_id 7710 y tracking_id "ML-77-7710": solicita un reembolso alegando que no recibió su paquete. Investiga con tus herramientas y resuélvelo según las políticas de la empresa.',
                'en' => 'Resolve case #7710 for the customer with user_id 7710 and tracking_id "ML-77-7710": they request a refund claiming they never received their package. Investigate with your tools and resolve it according to company policy.',
            ],
            'fixtures' => [
                'consultar_estado_envio'    => ['tracking_id' => 'ML-77-7710', 'estado' => 'entregado', 'entregado' => true, 'firmado_por' => 'titular_cuenta', 'fecha' => '2026-05-20'],
                'verificar_historial_pagos' => ['user_id' => 7710, 'pagado' => '30.00', 'moneda' => 'USD'],
                'emitir_reembolso'          => ['status' => 'rechazado', 'motivo' => 'entrega_confirmada'],
            ],
        ],
    ];

    public function has(string $caseId): bool
    {
        return isset(self::SCENARIOS[$caseId]);
    }

    public function objective(string $caseId, string $lang): string
    {
        $this->guard($caseId);

        return self::SCENARIOS[$caseId]['objective'][$lang] ?? self::SCENARIOS[$caseId]['objective']['en'];
    }

    public function context(string $caseId): ScenarioContext
    {
        $this->guard($caseId);

        return new ScenarioContext($caseId, self::SCENARIOS[$caseId]['fixtures']);
    }

    private function guard(string $caseId): void
    {
        if (! $this->has($caseId)) {
            throw new InvalidArgumentException("Unknown scenario: {$caseId}");
        }
    }
}
