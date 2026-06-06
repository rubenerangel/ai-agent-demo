<?php

namespace Tests\Unit\Services\Agent;

use App\Services\Agent\ScenarioContext;
use App\Services\Agent\ScenarioRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('unit')]
class ScenarioRepositoryTest extends TestCase
{
    #[Test]
    public function it_knows_which_cases_exist(): void
    {
        // Arrange
        $repo = new ScenarioRepository();

        // Act & Assert
        $this->assertTrue($repo->has('A'));
        $this->assertTrue($repo->has('B'));
        $this->assertFalse($repo->has('Z'));
    }

    #[Test]
    public function it_returns_a_localized_objective(): void
    {
        // Arrange
        $repo = new ScenarioRepository();

        // Act
        $es = $repo->objective('A', 'es');
        $en = $repo->objective('A', 'en');

        // Assert
        $this->assertStringContainsString('#9923', $es);
        $this->assertStringContainsString('#9923', $en);
        $this->assertNotSame($es, $en);
    }

    #[Test]
    public function it_returns_a_context_with_case_fixtures(): void
    {
        // Arrange
        $repo = new ScenarioRepository();

        // Act
        $context = $repo->context('B');

        // Assert
        $this->assertInstanceOf(ScenarioContext::class, $context);
        $this->assertSame('B', $context->caseId);
        $this->assertSame('entregado', $context->fixtureFor('consultar_estado_envio')['estado']);
        $this->assertSame([], $context->fixtureFor('herramienta_inexistente'));
    }

    #[Test]
    public function it_throws_for_an_unknown_case_id(): void
    {
        // Arrange
        $repo = new ScenarioRepository();

        // Act & Assert
        $this->expectException(\InvalidArgumentException::class);
        $repo->context('Z');
    }
}
