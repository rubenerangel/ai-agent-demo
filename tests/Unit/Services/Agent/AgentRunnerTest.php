<?php

namespace Tests\Unit\Services\Agent;

use App\Services\Agent\AgentRunner;
use App\Services\Agent\ScenarioRepository;
use App\Services\Agent\Tools\CheckPaymentHistoryTool;
use App\Services\Agent\Tools\CheckShipmentStatusTool;
use App\Services\Agent\Tools\IssueRefundTool;
use App\Services\Agent\ToolRegistry;
use App\Services\AnthropicService;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('unit')]
class AgentRunnerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function registry(): ToolRegistry
    {
        return new ToolRegistry([
            new CheckShipmentStatusTool(),
            new CheckPaymentHistoryTool(),
            new IssueRefundTool(),
        ]);
    }

    #[Test]
    public function it_runs_the_tool_loop_until_end_turn_and_builds_trace(): void
    {
        // Arrange
        $toolUse1 = [
            'content'     => [
                ['type' => 'text', 'text' => 'Ubico el paquete.'],
                ['type' => 'tool_use', 'id' => 't1', 'name' => 'consultar_estado_envio', 'input' => ['tracking_id' => 'ML-77-9923']],
            ],
            'stop_reason' => 'tool_use',
        ];
        $toolUse2 = [
            'content'     => [
                ['type' => 'tool_use', 'id' => 't2', 'name' => 'emitir_reembolso', 'input' => ['user_id' => 9923, 'monto' => '50.00']],
            ],
            'stop_reason' => 'tool_use',
        ];
        $endTurn = [
            'content'     => [['type' => 'text', 'text' => 'He aprobado tu reembolso de $50.']],
            'stop_reason' => 'end_turn',
        ];

        $anthropic = Mockery::mock(AnthropicService::class);
        $anthropic->shouldReceive('chatWithTools')
            ->times(3)
            ->andReturn($toolUse1, $toolUse2, $endTurn);

        $runner  = new AgentRunner($anthropic, $this->registry());
        $context = (new ScenarioRepository())->context('A');

        // Act
        $trace = $runner->run('You are an agent.', 'Resolver el caso #9923', $context);

        // Assert
        $array = $trace->toArray();
        $this->assertSame('reembolso_aprobado', $array['outcome']);
        $types = array_column($array['steps'], 'type');
        $this->assertContains('thinking', $types);
        $this->assertContains('tool_call', $types);
        $this->assertContains('tool_result', $types);
        $this->assertSame('final_decision', $array['steps'][count($array['steps']) - 1]['type']);
    }

    #[Test]
    public function it_stops_and_marks_incomplete_at_iteration_limit(): void
    {
        // Arrange
        $loopForever = [
            'content'     => [['type' => 'tool_use', 'id' => 't', 'name' => 'consultar_estado_envio', 'input' => []]],
            'stop_reason' => 'tool_use',
        ];

        $anthropic = Mockery::mock(AnthropicService::class);
        $anthropic->shouldReceive('chatWithTools')->times(6)->andReturn($loopForever);

        $runner  = new AgentRunner($anthropic, $this->registry());
        $context = (new ScenarioRepository())->context('A');

        // Act
        $trace = $runner->run('sys', 'obj', $context);

        // Assert
        $this->assertSame('incompleto', $trace->outcome());
    }
}
