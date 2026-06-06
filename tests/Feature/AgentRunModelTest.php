<?php

namespace Tests\Feature;

use App\Models\AgentRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('integration')]
class AgentRunModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_persists_an_agent_run(): void
    {
        // Act
        AgentRun::create([
            'case'    => 'A',
            'lang'    => 'es',
            'outcome' => 'reembolso_aprobado',
            'trace'   => json_encode(['objective' => 'x', 'steps' => []]),
        ]);

        // Assert
        $this->assertDatabaseHas('agent_runs', [
            'case'    => 'A',
            'outcome' => 'reembolso_aprobado',
        ]);
    }
}
