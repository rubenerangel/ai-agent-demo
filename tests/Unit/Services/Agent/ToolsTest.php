<?php

namespace Tests\Unit\Services\Agent;

use App\Services\Agent\ScenarioContext;
use App\Services\Agent\Tools\CheckPaymentHistoryTool;
use App\Services\Agent\Tools\CheckShipmentStatusTool;
use App\Services\Agent\Tools\IssueRefundTool;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('unit')]
class ToolsTest extends TestCase
{
    #[Test]
    public function it_exposes_spanish_name_and_returns_shipment_fixture(): void
    {
        // Arrange
        $tool    = new CheckShipmentStatusTool();
        $context = new ScenarioContext('A', ['consultar_estado_envio' => ['estado' => 'robado_en_logistica']]);

        // Act
        $output = $tool->execute(['tracking_id' => 'ML-77'], $context);

        // Assert
        $this->assertSame('consultar_estado_envio', $tool->name());
        $this->assertArrayHasKey('tracking_id', $tool->inputSchema()['properties']);
        $this->assertSame('robado_en_logistica', $output['estado']);
    }

    #[Test]
    public function it_returns_payment_fixture(): void
    {
        // Arrange
        $tool    = new CheckPaymentHistoryTool();
        $context = new ScenarioContext('A', ['verificar_historial_pagos' => ['pagado' => '50.00']]);

        // Act
        $output = $tool->execute(['user_id' => 9923], $context);

        // Assert
        $this->assertSame('verificar_historial_pagos', $tool->name());
        $this->assertArrayHasKey('user_id', $tool->inputSchema()['properties']);
        $this->assertSame('50.00', $output['pagado']);
    }

    #[Test]
    public function it_returns_refund_fixture(): void
    {
        // Arrange
        $tool    = new IssueRefundTool();
        $context = new ScenarioContext('A', ['emitir_reembolso' => ['status' => 'ok']]);

        // Act
        $output = $tool->execute(['user_id' => 9923, 'monto' => '50.00'], $context);

        // Assert
        $this->assertSame('emitir_reembolso', $tool->name());
        $this->assertArrayHasKey('user_id', $tool->inputSchema()['properties']);
        $this->assertArrayHasKey('monto', $tool->inputSchema()['properties']);
        $this->assertSame('ok', $output['status']);
    }
}
