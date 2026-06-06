<?php

namespace Tests\Unit\Services\Agent;

use App\Services\Agent\Tools\CheckPaymentHistoryTool;
use App\Services\Agent\Tools\CheckShipmentStatusTool;
use App\Services\Agent\Tools\IssueRefundTool;
use App\Services\Agent\ToolRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('unit')]
class ToolRegistryTest extends TestCase
{
    private function registry(): ToolRegistry
    {
        return new ToolRegistry([
            new CheckShipmentStatusTool(),
            new CheckPaymentHistoryTool(),
            new IssueRefundTool(),
        ]);
    }

    #[Test]
    public function it_builds_the_anthropic_tools_payload(): void
    {
        // Act
        $payload = $this->registry()->toAnthropicPayload();

        // Assert
        $this->assertCount(3, $payload);
        $this->assertSame('consultar_estado_envio', $payload[0]['name']);
        $this->assertArrayHasKey('description', $payload[0]);
        $this->assertArrayHasKey('input_schema', $payload[0]);
    }

    #[Test]
    public function it_resolves_a_tool_by_name(): void
    {
        // Act
        $tool = $this->registry()->get('emitir_reembolso');

        // Assert
        $this->assertInstanceOf(IssueRefundTool::class, $tool);
    }

    #[Test]
    public function it_throws_for_an_unknown_tool(): void
    {
        // Assert
        $this->expectException(InvalidArgumentException::class);

        // Act
        $this->registry()->get('herramienta_inexistente');
    }
}
