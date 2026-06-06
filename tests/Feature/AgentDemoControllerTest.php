<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('feature')]
class AgentDemoControllerTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAgentConversation(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push([
                    'content'     => [
                        ['type' => 'text', 'text' => 'Ubico el paquete.'],
                        ['type' => 'tool_use', 'id' => 't1', 'name' => 'consultar_estado_envio', 'input' => ['tracking_id' => 'ML-77-9923']],
                    ],
                    'stop_reason' => 'tool_use',
                ], 200)
                ->push([
                    'content'     => [
                        ['type' => 'tool_use', 'id' => 't2', 'name' => 'emitir_reembolso', 'input' => ['user_id' => 9923, 'monto' => '50.00']],
                    ],
                    'stop_reason' => 'tool_use',
                ], 200)
                ->push([
                    'content'     => [['type' => 'text', 'text' => 'He aprobado tu reembolso de $50.']],
                    'stop_reason' => 'end_turn',
                ], 200),
        ]);
    }

    #[Test]
    public function it_runs_the_agent_and_returns_a_trace(): void
    {
        // Arrange
        $this->fakeAgentConversation();

        // Act
        $response = $this->postJson('/api/agent-demo/run', ['case' => 'A', 'lang' => 'es']);

        // Assert
        $response->assertStatus(200)
            ->assertJsonPath('outcome', 'reembolso_aprobado')
            ->assertJsonStructure(['objective', 'steps', 'stop_reason', 'outcome']);

        $this->assertDatabaseHas('agent_runs', ['case' => 'A', 'outcome' => 'reembolso_aprobado']);
    }

    #[Test]
    public function it_rejects_an_unknown_case(): void
    {
        // Act
        $response = $this->postJson('/api/agent-demo/run', ['case' => 'Z']);

        // Assert
        $response->assertStatus(422)->assertJsonValidationErrors(['case']);
    }

    #[Test]
    public function it_returns_503_when_the_api_fails(): void
    {
        // Arrange
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'down'], 500)]);

        // Act
        $response = $this->postJson('/api/agent-demo/run', ['case' => 'A', 'lang' => 'en']);

        // Assert
        $response->assertStatus(503);
    }

    #[Test]
    public function it_serves_the_demo_page(): void
    {
        // Act
        $response = $this->get('/es/agent-demo');

        // Assert
        $response->assertStatus(200);
    }
}
