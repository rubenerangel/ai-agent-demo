<?php

namespace Tests\Unit\Services\Agent;

use App\Services\Agent\AgentTrace;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('unit')]
class AgentTraceTest extends TestCase
{
    #[Test]
    public function it_builds_an_ordered_trace_and_derives_approved_outcome(): void
    {
        // Arrange
        $trace = new AgentTrace('Resolver #9923');

        // Act
        $trace->addThinking('Ubico el paquete.');
        $trace->addToolCall('consultar_estado_envio', ['tracking_id' => 'ML-77']);
        $trace->addToolResult('consultar_estado_envio', ['estado' => 'robado_en_logistica']);
        $trace->addToolCall('emitir_reembolso', ['monto' => '50.00']);
        $trace->addToolResult('emitir_reembolso', ['status' => 'ok', 'ref' => 'RFND-1']);
        $trace->finalize('Reembolso aprobado.');

        // Assert
        $array = $trace->toArray();
        $this->assertSame('Resolver #9923', $array['objective']);
        $this->assertSame('reembolso_aprobado', $array['outcome']);
        $this->assertSame('thinking', $array['steps'][0]['type']);
        $this->assertSame('final_decision', $array['steps'][5]['type']);
        $this->assertSame('reembolso_aprobado', $array['steps'][5]['outcome']);
        $this->assertSame('end_turn', $array['stop_reason']);
    }

    #[Test]
    public function it_derives_rejected_outcome_when_refund_not_issued_ok(): void
    {
        // Arrange
        $trace = new AgentTrace('Resolver #7710');

        // Act
        $trace->addToolCall('consultar_estado_envio', []);
        $trace->addToolResult('consultar_estado_envio', ['estado' => 'entregado']);
        $trace->finalize('Reembolso rechazado.');

        // Assert
        $this->assertSame('reembolso_rechazado', $trace->outcome());
    }

    #[Test]
    public function it_marks_incomplete_when_iteration_limit_reached(): void
    {
        // Arrange
        $trace = new AgentTrace('Resolver #9923');

        // Act
        $trace->markIncomplete();

        // Assert
        $array = $trace->toArray();
        $this->assertSame('incompleto', $array['outcome']);
        $this->assertSame('max_iterations', $array['stop_reason']);
        $this->assertSame('final_decision', $array['steps'][0]['type']);
    }
}
