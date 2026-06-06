# Demo interactiva de Agente de IA — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Construir una página `/{lang}/agent-demo` que ejecuta un agente de IA real (tool-calling contra Anthropic) sobre un caso de reembolso de e-commerce y reproduce su razonamiento paso a paso (diagrama de flujo + log de terminal).

**Architecture:** Backend "run-then-replay": `AgentDemoController` recibe un caso, `AgentRunner` corre el loop de tool-use real contra `AnthropicService`, ejecutando herramientas simuladas (`AgentTool`) cuyos datos vienen de `ScenarioRepository`. Devuelve un `AgentTrace` (JSON estructurado) que el frontend anima. Todo con DI por constructor para testear con mocks.

**Tech Stack:** Laravel 10, PHP 8.1, Anthropic Messages API (tools), Blade + CSS/JS inline (layout terminal), PHPUnit 10 + Mockery, SQLite.

---

## File Structure

**Crear:**
- `app/Services/Agent/AgentTrace.php` — value object que acumula los pasos y deriva el desenlace.
- `app/Services/Agent/ScenarioContext.php` — fixtures del caso activo.
- `app/Services/Agent/ScenarioRepository.php` — define los casos A y B (objetivo + fixtures).
- `app/Services/Agent/Contracts/AgentTool.php` — interface de herramienta.
- `app/Services/Agent/Tools/CheckShipmentStatusTool.php`
- `app/Services/Agent/Tools/CheckPaymentHistoryTool.php`
- `app/Services/Agent/Tools/IssueRefundTool.php`
- `app/Services/Agent/ToolRegistry.php` — colección de herramientas → payload Anthropic + lookup.
- `app/Services/Agent/AgentRunner.php` — orquesta el loop de tool-use.
- `app/Http/Controllers/AgentDemoController.php`
- `app/Models/AgentRun.php`
- `database/migrations/2026_06_04_000000_create_agent_runs_table.php`
- `resources/views/agent-demo.blade.php`
- Tests: `tests/Unit/Services/Agent/AgentTraceTest.php`, `ScenarioRepositoryTest.php`, `ToolRegistryTest.php`, `ToolsTest.php`, `AgentRunnerTest.php`, `tests/Unit/Services/AnthropicServiceToolsTest.php`, `tests/Feature/AgentDemoControllerTest.php`.

**Modificar:**
- `app/Services/AnthropicService.php` — añadir `chatWithTools()` + helper privado `send()` (DRY).
- `app/Providers/AppServiceProvider.php` — bind `ToolRegistry` con las 3 herramientas.
- `routes/web.php` — ruta `GET /{lang}/agent-demo`.
- `routes/api.php` — ruta `POST /api/agent-demo/run`.
- `lang/es.json`, `lang/en.json` — claves de UI.

---

## Task 1: AgentTrace (value object)

**Files:**
- Create: `app/Services/Agent/AgentTrace.php`
- Test: `tests/Unit/Services/Agent/AgentTraceTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AgentTraceTest`
Expected: FAIL with "Class App\Services\Agent\AgentTrace not found".

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Services\Agent;

class AgentTrace
{
    /** @var array<int, array<string, mixed>> */
    private array $steps = [];

    private string $outcome = 'incompleto';

    private string $stopReason = 'end_turn';

    public function __construct(private readonly string $objective) {}

    public function addThinking(string $text): void
    {
        $this->steps[] = ['type' => 'thinking', 'text' => $text];
    }

    public function addToolCall(string $tool, array $input): void
    {
        $this->steps[] = ['type' => 'tool_call', 'tool' => $tool, 'input' => $input];
    }

    public function addToolResult(string $tool, array $output): void
    {
        $this->steps[] = ['type' => 'tool_result', 'tool' => $tool, 'output' => $output];
    }

    public function finalize(string $text): void
    {
        $this->outcome    = $this->deriveOutcome();
        $this->stopReason = 'end_turn';
        $this->steps[]    = ['type' => 'final_decision', 'text' => $text, 'outcome' => $this->outcome];
    }

    public function markIncomplete(): void
    {
        $this->outcome    = 'incompleto';
        $this->stopReason = 'max_iterations';
        $this->steps[]    = [
            'type'    => 'final_decision',
            'text'    => 'El agente no alcanzó una decisión dentro del límite de pasos.',
            'outcome' => 'incompleto',
        ];
    }

    public function outcome(): string
    {
        return $this->outcome;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'objective'   => $this->objective,
            'steps'       => $this->steps,
            'stop_reason' => $this->stopReason,
            'outcome'     => $this->outcome,
        ];
    }

    private function deriveOutcome(): string
    {
        foreach ($this->steps as $step) {
            if (($step['type'] ?? '') === 'tool_result'
                && ($step['tool'] ?? '') === 'emitir_reembolso'
                && (($step['output']['status'] ?? '') === 'ok')) {
                return 'reembolso_aprobado';
            }
        }

        return 'reembolso_rechazado';
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AgentTraceTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Agent/AgentTrace.php tests/Unit/Services/Agent/AgentTraceTest.php
git commit -m "feat(agent): add AgentTrace value object with outcome derivation"
```

---

## Task 2: ScenarioContext + ScenarioRepository

**Files:**
- Create: `app/Services/Agent/ScenarioContext.php`
- Create: `app/Services/Agent/ScenarioRepository.php`
- Test: `tests/Unit/Services/Agent/ScenarioRepositoryTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ScenarioRepositoryTest`
Expected: FAIL with "Class ... ScenarioContext not found".

- [ ] **Step 3: Write minimal implementation**

`app/Services/Agent/ScenarioContext.php`:

```php
<?php

namespace App\Services\Agent;

class ScenarioContext
{
    /** @param array<string, array<string, mixed>> $fixtures */
    public function __construct(
        public readonly string $caseId,
        private readonly array $fixtures,
    ) {}

    /** @return array<string, mixed> */
    public function fixtureFor(string $toolName): array
    {
        return $this->fixtures[$toolName] ?? [];
    }
}
```

`app/Services/Agent/ScenarioRepository.php`:

```php
<?php

namespace App\Services\Agent;

use InvalidArgumentException;

class ScenarioRepository
{
    private const SCENARIOS = [
        'A' => [
            'objective' => [
                'es' => 'Resolver el caso #9923: el cliente reporta que su paquete nunca llegó y solicita un reembolso. Resuélvelo según las políticas de la empresa.',
                'en' => 'Resolve case #9923: the customer reports their package never arrived and is requesting a refund. Resolve it according to company policy.',
            ],
            'fixtures' => [
                'consultar_estado_envio'    => ['tracking_id' => 'ML-77-9923', 'estado' => 'robado_en_logistica', 'entregado' => false],
                'verificar_historial_pagos' => ['user_id' => 9923, 'pagado' => '50.00', 'moneda' => 'USD'],
                'emitir_reembolso'          => ['status' => 'ok', 'ref' => 'RFND-9923', 'monto' => '50.00'],
            ],
        ],
        'B' => [
            'objective' => [
                'es' => 'Resolver el caso #7710: el cliente solicita un reembolso alegando que no recibió su paquete. Resuélvelo según las políticas de la empresa.',
                'en' => 'Resolve case #7710: the customer requests a refund claiming they never received their package. Resolve it according to company policy.',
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ScenarioRepositoryTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Agent/ScenarioContext.php app/Services/Agent/ScenarioRepository.php tests/Unit/Services/Agent/ScenarioRepositoryTest.php
git commit -m "feat(agent): add scenario repository with refund cases A and B"
```

---

## Task 3: AgentTool interface + three tools

**Files:**
- Create: `app/Services/Agent/Contracts/AgentTool.php`
- Create: `app/Services/Agent/Tools/CheckShipmentStatusTool.php`
- Create: `app/Services/Agent/Tools/CheckPaymentHistoryTool.php`
- Create: `app/Services/Agent/Tools/IssueRefundTool.php`
- Test: `tests/Unit/Services/Agent/ToolsTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
    public function shipment_tool_exposes_spanish_name_and_returns_fixture(): void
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
    public function payment_tool_returns_fixture(): void
    {
        // Arrange
        $tool    = new CheckPaymentHistoryTool();
        $context = new ScenarioContext('A', ['verificar_historial_pagos' => ['pagado' => '50.00']]);

        // Act
        $output = $tool->execute(['user_id' => 9923], $context);

        // Assert
        $this->assertSame('verificar_historial_pagos', $tool->name());
        $this->assertSame('50.00', $output['pagado']);
    }

    #[Test]
    public function refund_tool_returns_fixture(): void
    {
        // Arrange
        $tool    = new IssueRefundTool();
        $context = new ScenarioContext('A', ['emitir_reembolso' => ['status' => 'ok']]);

        // Act
        $output = $tool->execute(['user_id' => 9923, 'monto' => '50.00'], $context);

        // Assert
        $this->assertSame('emitir_reembolso', $tool->name());
        $this->assertSame('ok', $output['status']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ToolsTest`
Expected: FAIL with "interface ... AgentTool not found" / class not found.

- [ ] **Step 3: Write minimal implementation**

`app/Services/Agent/Contracts/AgentTool.php`:

```php
<?php

namespace App\Services\Agent\Contracts;

use App\Services\Agent\ScenarioContext;

interface AgentTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON schema for the tool input */
    public function inputSchema(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(array $input, ScenarioContext $context): array;
}
```

`app/Services/Agent/Tools/CheckShipmentStatusTool.php`:

```php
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
```

`app/Services/Agent/Tools/CheckPaymentHistoryTool.php`:

```php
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
```

`app/Services/Agent/Tools/IssueRefundTool.php`:

```php
<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\Contracts\AgentTool;
use App\Services\Agent\ScenarioContext;

class IssueRefundTool implements AgentTool
{
    public function name(): string
    {
        return 'emitir_reembolso';
    }

    public function description(): string
    {
        return 'Emite un reembolso al usuario por el monto indicado. Úsalo SOLO cuando la política autoriza el reembolso.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'description' => 'ID del usuario'],
                'monto'   => ['type' => 'string', 'description' => 'Monto a reembolsar, p.ej. "50.00"'],
            ],
            'required'   => ['user_id', 'monto'],
        ];
    }

    public function execute(array $input, ScenarioContext $context): array
    {
        return $context->fixtureFor($this->name());
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ToolsTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Agent/Contracts/AgentTool.php app/Services/Agent/Tools/ tests/Unit/Services/Agent/ToolsTest.php
git commit -m "feat(agent): add AgentTool contract and three simulated refund tools"
```

---

## Task 4: ToolRegistry

**Files:**
- Create: `app/Services/Agent/ToolRegistry.php`
- Test: `tests/Unit/Services/Agent/ToolRegistryTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ToolRegistryTest`
Expected: FAIL with "Class ... ToolRegistry not found".

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Services\Agent;

use App\Services\Agent\Contracts\AgentTool;
use InvalidArgumentException;

class ToolRegistry
{
    /** @var array<string, AgentTool> */
    private array $tools = [];

    /** @param iterable<AgentTool> $tools */
    public function __construct(iterable $tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): AgentTool
    {
        if (! isset($this->tools[$name])) {
            throw new InvalidArgumentException("Unknown tool: {$name}");
        }

        return $this->tools[$name];
    }

    /** @return array<int, array<string, mixed>> */
    public function toAnthropicPayload(): array
    {
        return array_values(array_map(static fn (AgentTool $tool): array => [
            'name'         => $tool->name(),
            'description'  => $tool->description(),
            'input_schema' => $tool->inputSchema(),
        ], $this->tools));
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ToolRegistryTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Agent/ToolRegistry.php tests/Unit/Services/Agent/ToolRegistryTest.php
git commit -m "feat(agent): add ToolRegistry for tool payload and lookup"
```

---

## Task 5: AnthropicService::chatWithTools

**Files:**
- Modify: `app/Services/AnthropicService.php`
- Test: `tests/Unit/Services/AnthropicServiceToolsTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Services;

use App\Services\AnthropicService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

#[Group('unit')]
class AnthropicServiceToolsTest extends TestCase
{
    #[Test]
    public function it_returns_raw_response_and_sends_tools_payload(): void
    {
        // Arrange
        Http::fake([
            '*' => Http::response([
                'content'     => [['type' => 'tool_use', 'id' => 't1', 'name' => 'consultar_estado_envio', 'input' => []]],
                'stop_reason' => 'tool_use',
            ], 200),
        ]);

        $service = $this->app->make(AnthropicService::class);
        $tools   = [['name' => 'consultar_estado_envio', 'description' => 'x', 'input_schema' => ['type' => 'object']]];

        // Act
        $result = $service->chatWithTools('You are an agent.', [['role' => 'user', 'content' => 'Resolve']], $tools);

        // Assert
        $this->assertSame('tool_use', $result['stop_reason']);
        $this->assertSame('consultar_estado_envio', $result['content'][0]['name']);

        Http::assertSent(function ($request) {
            return isset($request['tools']) && $request['tools'][0]['name'] === 'consultar_estado_envio';
        });
    }

    #[Test]
    public function it_throws_runtime_exception_on_api_error(): void
    {
        // Arrange
        Http::fake(['*' => Http::response(['error' => 'bad'], 500)]);
        $service = $this->app->make(AnthropicService::class);

        // Assert
        $this->expectException(RuntimeException::class);

        // Act
        $service->chatWithTools('sys', [['role' => 'user', 'content' => 'hi']], []);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AnthropicServiceToolsTest`
Expected: FAIL with "Call to undefined method ... chatWithTools()".

- [ ] **Step 3: Write the implementation**

Replace the body of `app/Services/AnthropicService.php` with (keeps `chat()` behavior, extracts `send()` for DRY, adds `chatWithTools()` with prompt caching):

```php
<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpClient;
use RuntimeException;

class AnthropicService
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';
    private const MODEL = 'claude-haiku-4-5-20251001';
    private const MAX_TOKENS = 500;
    private const AGENT_MAX_TOKENS = 1024;

    public function __construct(private readonly HttpClient $http) {}

    /**
     * Send a chat conversation and return the assistant's text reply.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     *
     * @throws RuntimeException
     */
    public function chat(string $systemPrompt, array $messages): string
    {
        $json = $this->send([
            'model'      => self::MODEL,
            'max_tokens' => self::MAX_TOKENS,
            'system'     => $systemPrompt,
            'messages'   => $messages,
        ]);

        return collect($json['content'] ?? [])
            ->pluck('text')
            ->filter()
            ->join('');
    }

    /**
     * Send a tool-enabled conversation and return the raw decoded response
     * (content blocks + stop_reason). The static prefix (system + tools) is
     * marked for prompt caching to reduce cost/latency across the agent loop.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function chatWithTools(string $systemPrompt, array $messages, array $tools): array
    {
        if ($tools !== []) {
            $tools[array_key_last($tools)]['cache_control'] = ['type' => 'ephemeral'];
        }

        return $this->send([
            'model'      => self::MODEL,
            'max_tokens' => self::AGENT_MAX_TOKENS,
            'system'     => [
                ['type' => 'text', 'text' => $systemPrompt, 'cache_control' => ['type' => 'ephemeral']],
            ],
            'tools'      => $tools,
            'messages'   => $messages,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function send(array $payload): array
    {
        $response = $this->http
            ->withHeaders([
                'x-api-key'         => config('services.anthropic.key'),
                'anthropic-version' => self::API_VERSION,
            ])
            ->post(self::API_URL, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Anthropic API error: ' . $response->status());
        }

        return $response->json();
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter="AnthropicServiceToolsTest|AnthropicServiceTest"`
Expected: PASS (both the new tools test and the existing `AnthropicServiceTest` still green — DRY refactor didn't break `chat()`).

- [ ] **Step 5: Commit**

```bash
git add app/Services/AnthropicService.php tests/Unit/Services/AnthropicServiceToolsTest.php
git commit -m "feat(agent): add chatWithTools to AnthropicService with prompt caching"
```

---

## Task 6: AgentRunner (the loop)

**Files:**
- Create: `app/Services/Agent/AgentRunner.php`
- Test: `tests/Unit/Services/Agent/AgentRunnerTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
        $anthropic->shouldReceive('chatWithTools')->andReturn($loopForever);

        $runner  = new AgentRunner($anthropic, $this->registry());
        $context = (new ScenarioRepository())->context('A');

        // Act
        $trace = $runner->run('sys', 'obj', $context);

        // Assert
        $this->assertSame('incompleto', $trace->outcome());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AgentRunnerTest`
Expected: FAIL with "Class ... AgentRunner not found".

- [ ] **Step 3: Write minimal implementation**

```php
<?php

namespace App\Services\Agent;

use App\Services\AnthropicService;
use Illuminate\Support\Collection;

class AgentRunner
{
    private const MAX_ITERATIONS = 6;

    public function __construct(
        private readonly AnthropicService $anthropic,
        private readonly ToolRegistry $registry,
    ) {}

    public function run(string $systemPrompt, string $objective, ScenarioContext $context): AgentTrace
    {
        $trace    = new AgentTrace($objective);
        $messages = [['role' => 'user', 'content' => $objective]];
        $tools    = $this->registry->toAnthropicPayload();

        for ($i = 0; $i < self::MAX_ITERATIONS; $i++) {
            $response   = $this->anthropic->chatWithTools($systemPrompt, $messages, $tools);
            $content    = $response['content'] ?? [];
            $stopReason = $response['stop_reason'] ?? 'end_turn';

            if ($stopReason !== 'tool_use') {
                $trace->finalize($this->textFrom($content));

                return $trace;
            }

            $toolResults = [];

            foreach ($content as $block) {
                $type = $block['type'] ?? null;

                if ($type === 'text' && trim($block['text'] ?? '') !== '') {
                    $trace->addThinking($block['text']);
                }

                if ($type === 'tool_use') {
                    $name  = $block['name'];
                    $input = $block['input'] ?? [];

                    $trace->addToolCall($name, $input);
                    $output = $this->registry->get($name)->execute($input, $context);
                    $trace->addToolResult($name, $output);

                    $toolResults[] = [
                        'type'        => 'tool_result',
                        'tool_use_id' => $block['id'],
                        'content'     => json_encode($output, JSON_UNESCAPED_UNICODE),
                    ];
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $content];
            $messages[] = ['role' => 'user', 'content' => $toolResults];
        }

        $trace->markIncomplete();

        return $trace;
    }

    /** @param array<int, array<string, mixed>> $content */
    private function textFrom(array $content): string
    {
        return (new Collection($content))
            ->where('type', 'text')
            ->pluck('text')
            ->filter()
            ->join(' ');
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AgentRunnerTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Agent/AgentRunner.php tests/Unit/Services/Agent/AgentRunnerTest.php
git commit -m "feat(agent): add AgentRunner tool-use loop with iteration cap"
```

---

## Task 7: Migration + AgentRun model

**Files:**
- Create: `database/migrations/2026_06_04_000000_create_agent_runs_table.php`
- Create: `app/Models/AgentRun.php`
- Test: `tests/Feature/AgentRunModelTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AgentRunModelTest`
Expected: FAIL — table `agent_runs` does not exist / class not found.

- [ ] **Step 3: Write the implementation**

`database/migrations/2026_06_04_000000_create_agent_runs_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->string('case', 8)->index();
            $table->char('lang', 2)->default('en');
            $table->string('outcome', 32);
            $table->longText('trace');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_runs');
    }
};
```

`app/Models/AgentRun.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentRun extends Model
{
    protected $fillable = ['case', 'lang', 'outcome', 'trace'];
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AgentRunModelTest`
Expected: PASS (1 test).

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_06_04_000000_create_agent_runs_table.php app/Models/AgentRun.php tests/Feature/AgentRunModelTest.php
git commit -m "feat(agent): add agent_runs table and AgentRun model"
```

---

## Task 8: Register ToolRegistry binding

**Files:**
- Modify: `app/Providers/AppServiceProvider.php`

- [ ] **Step 1: Add the binding in `register()`**

Add these imports at the top of `app/Providers/AppServiceProvider.php`:

```php
use App\Services\Agent\Tools\CheckPaymentHistoryTool;
use App\Services\Agent\Tools\CheckShipmentStatusTool;
use App\Services\Agent\Tools\IssueRefundTool;
use App\Services\Agent\ToolRegistry;
```

Inside the `register()` method body, add:

```php
$this->app->singleton(ToolRegistry::class, fn () => new ToolRegistry([
    new CheckShipmentStatusTool(),
    new CheckPaymentHistoryTool(),
    new IssueRefundTool(),
]));
```

- [ ] **Step 2: Verify the container resolves AgentRunner**

Run: `php artisan tinker --execute="app(App\Services\Agent\AgentRunner::class); echo 'OK';"`
Expected: prints `OK` with no binding error.

- [ ] **Step 3: Commit**

```bash
git add app/Providers/AppServiceProvider.php
git commit -m "chore(agent): bind ToolRegistry with refund tools in container"
```

---

## Task 9: Controller + routes (feature)

**Files:**
- Create: `app/Http/Controllers/AgentDemoController.php`
- Modify: `routes/web.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/AgentDemoControllerTest.php`

- [ ] **Step 1: Write the failing test**

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AgentDemoControllerTest`
Expected: FAIL — route `/api/agent-demo/run` not defined (404).

- [ ] **Step 3: Write the controller**

`app/Http/Controllers/AgentDemoController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\AgentRun;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\ScenarioRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class AgentDemoController extends Controller
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
You are an autonomous customer-support agent for an e-commerce marketplace (similar to Mercado Libre).
Your goal is to resolve refund claims by USING THE AVAILABLE TOOLS to gather the facts BEFORE deciding. Never assume facts you have not verified with a tool.

REFUND POLICY:
- If the package was lost or stolen in logistics and was NOT delivered, the customer is not at fault: APPROVE a full refund for the amount paid. You must check the shipment status AND the payment amount, then issue the refund with the emitir_reembolso tool.
- If the package was delivered and signed for by the customer, DO NOT issue any refund: politely REJECT the claim and explain why, referencing the delivery confirmation.

PROCESS:
- Reason step by step. First locate the package, then verify the payment if needed, then act.
- Use the tools; never invent tracking data or amounts.
- When you reach a conclusion, write a brief final message (2-3 sentences) addressed to the customer explaining your decision.
PROMPT;

    public function __construct(
        private readonly AgentRunner $runner,
        private readonly ScenarioRepository $scenarios,
    ) {}

    public function show(string $lang): View
    {
        return view('agent-demo');
    }

    public function run(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'case' => ['required', 'string', Rule::in(['A', 'B'])],
            'lang' => ['sometimes', 'in:en,es'],
        ]);

        $lang   = $validated['lang'] ?? 'en';
        $caseId = $validated['case'];

        $langInstruction = $lang === 'es'
            ? 'Write the final message to the customer in Spanish.'
            : 'Write the final message to the customer in English.';

        $systemPrompt = self::SYSTEM_PROMPT . "\n\n" . $langInstruction;

        try {
            $trace = $this->runner->run(
                $systemPrompt,
                $this->scenarios->objective($caseId, $lang),
                $this->scenarios->context($caseId),
            );
        } catch (RuntimeException) {
            return response()->json(['error' => __('Agent ConnError')], 503);
        }

        AgentRun::create([
            'case'    => $caseId,
            'lang'    => $lang,
            'outcome' => $trace->outcome(),
            'trace'   => json_encode($trace->toArray(), JSON_UNESCAPED_UNICODE),
        ]);

        return response()->json($trace->toArray());
    }
}
```

- [ ] **Step 4: Add the web route**

In `routes/web.php`, add the import near the top (after the existing `use App\Http\Controllers\BlogController;`):

```php
use App\Http\Controllers\AgentDemoController;
```

Inside the `Route::group(['prefix' => '{lang}', ...])` closure (next to the blog routes), add:

```php
    Route::get('/agent-demo', [AgentDemoController::class, 'show'])->name('agent.demo');
```

- [ ] **Step 5: Add the api route**

In `routes/api.php`, add the import near the top (after `use App\Http\Controllers\AiChatController;`):

```php
use App\Http\Controllers\AgentDemoController;
```

At the end of the file add:

```php
Route::post('/agent-demo/run', [AgentDemoController::class, 'run'])->middleware('throttle:10,1');
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=AgentDemoControllerTest`
Expected: PASS (4 tests). (Note: `it_serves_the_demo_page` requires the view from Task 10; if running before Task 10, expect that single assertion to fail — implement Task 10 next and re-run.)

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/AgentDemoController.php routes/web.php routes/api.php tests/Feature/AgentDemoControllerTest.php
git commit -m "feat(agent): add AgentDemoController, routes and feature tests"
```

---

## Task 10: Lang keys

**Files:**
- Modify: `lang/es.json`
- Modify: `lang/en.json`

- [ ] **Step 1: Add keys to `lang/es.json`**

Add these key/value pairs (merge into the existing JSON object — do not remove existing keys):

```json
"Agent Demo Label": "agente_ia",
"Agent Demo Title": "Agente de IA en vivo",
"Agent Demo Desc": "Un agente real que usa herramientas y decide por sí mismo cómo resolver un reclamo. Elige un caso y observa su razonamiento paso a paso.",
"Agent Select Case": "Selecciona un caso",
"Agent Case A Label": "Caso #9923 · \"Mi paquete no llegó\"",
"Agent Case A Desc": "El cliente no recibió su pedido.",
"Agent Case B Label": "Caso #7710 · Solicita reembolso",
"Agent Case B Desc": "Reclamo sobre un pedido marcado como entregado.",
"Agent Plan Label": "plan del agente",
"Agent Log Label": "log detallado",
"Agent Running": "agente trabajando...",
"Agent Goal": "Objetivo",
"Agent Decision": "decisión",
"Agent Outcome Approved": "REEMBOLSO APROBADO",
"Agent Outcome Rejected": "REEMBOLSO RECHAZADO",
"Agent Outcome Incomplete": "SIN DECISIÓN",
"Agent ConnError": "Error de conexión con el motor del agente. Intenta de nuevo."
```

- [ ] **Step 2: Add the same keys to `lang/en.json`**

```json
"Agent Demo Label": "ai_agent",
"Agent Demo Title": "Live AI Agent",
"Agent Demo Desc": "A real agent that uses tools and decides on its own how to resolve a claim. Pick a case and watch its step-by-step reasoning.",
"Agent Select Case": "Select a case",
"Agent Case A Label": "Case #9923 · \"My package never arrived\"",
"Agent Case A Desc": "The customer did not receive their order.",
"Agent Case B Label": "Case #7710 · Requests a refund",
"Agent Case B Desc": "Claim about an order marked as delivered.",
"Agent Plan Label": "agent plan",
"Agent Log Label": "detailed log",
"Agent Running": "agent working...",
"Agent Goal": "Goal",
"Agent Decision": "decision",
"Agent Outcome Approved": "REFUND APPROVED",
"Agent Outcome Rejected": "REFUND REJECTED",
"Agent Outcome Incomplete": "NO DECISION",
"Agent ConnError": "Connection error with the agent engine. Please try again."
```

- [ ] **Step 3: Verify JSON is valid**

Run: `php -r "json_decode(file_get_contents('lang/es.json'), true, 512, JSON_THROW_ON_ERROR); json_decode(file_get_contents('lang/en.json'), true, 512, JSON_THROW_ON_ERROR); echo 'OK';"`
Expected: prints `OK` (no JSON syntax error).

- [ ] **Step 4: Commit**

```bash
git add lang/es.json lang/en.json
git commit -m "feat(agent): add i18n strings for agent demo"
```

---

## Task 11: View (blade + replay UI)

**Files:**
- Create: `resources/views/agent-demo.blade.php`

- [ ] **Step 1: Create the view**

`resources/views/agent-demo.blade.php`:

```blade
<x-layouts.layout-terminal title=" | {{ __('Agent Demo Title') }}">

    <style>
        .agent-wrap { max-width: 1100px; margin: 0 auto; padding: 8rem 2rem 4rem; }
        .agent-tickets { display: flex; gap: 1rem; flex-wrap: wrap; margin: 1.5rem 0 2rem; }
        .agent-ticket {
            flex: 1; min-width: 240px; text-align: left; cursor: pointer;
            background: var(--bg-terminal); border: 1px solid var(--border);
            border-radius: 8px; padding: 1rem 1.25rem; color: var(--text);
            font-family: var(--font-mono); transition: all .25s;
        }
        .agent-ticket:hover { border-color: var(--green-mid); }
        .agent-ticket.active { border-color: var(--green); box-shadow: 0 0 16px var(--green-dim); }
        .agent-ticket:disabled { opacity: .5; cursor: not-allowed; }
        .agent-ticket .t-id { color: var(--text-muted); font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; }
        .agent-ticket .t-name { display: block; margin-top: .35rem; color: var(--green); font-size: .9rem; }
        .agent-ticket .t-desc { display: block; margin-top: .25rem; color: var(--text-muted); font-size: .8rem; }

        .agent-panel-label { color: var(--text-muted); font-size: .7rem; text-transform: uppercase; letter-spacing: .1em; margin: 1.5rem 0 .6rem; }

        .agent-flow { display: flex; align-items: stretch; gap: .5rem; flex-wrap: wrap; min-height: 70px; }
        .agent-flow:empty::after { content: '—'; color: var(--text-muted); }
        .flow-node {
            background: var(--bg-terminal); border: 1px solid var(--border); border-radius: 6px;
            padding: .55rem .75rem; font-size: .72rem; color: var(--text); display: flex; flex-direction: column; gap: .15rem;
            opacity: 0; transform: translateY(6px); transition: all .35s;
        }
        .flow-node.show { opacity: 1; transform: translateY(0); }
        .flow-node.running { border-color: var(--amber); box-shadow: 0 0 10px rgba(255,184,0,.25); }
        .flow-node.done { border-color: var(--green); }
        .flow-node.goal { border-color: var(--green-mid); }
        .flow-node.reject { border-color: #ff5c5c; box-shadow: 0 0 10px rgba(255,92,92,.25); }
        .flow-node .n-lbl { color: var(--text-muted); font-size: .6rem; text-transform: uppercase; letter-spacing: .06em; }
        .flow-arrow { align-self: center; color: var(--green-mid); }

        .agent-terminal { background: #000; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; min-height: 220px; max-height: 420px; overflow-y: auto; font-size: .82rem; line-height: 1.7; }
        .agent-terminal .ln { white-space: pre-wrap; word-break: break-word; }
        .agent-terminal .pfx-agent { color: var(--green); }
        .agent-terminal .pfx-tool { color: #5b8def; }
        .agent-terminal .pfx-res { color: var(--text-muted); }
        .agent-terminal .pfx-dec { color: var(--amber); }
        .agent-terminal .pfx-err { color: #ff5c5c; }
        .agent-terminal .json { color: var(--text-muted); }

        .agent-badge { display: inline-block; margin-top: 1rem; padding: .4rem .8rem; border-radius: 4px; font-size: .8rem; font-weight: 700; letter-spacing: .05em; }
        .agent-badge.approved { color: var(--green); border: 1px solid var(--green); }
        .agent-badge.rejected { color: #ff5c5c; border: 1px solid #ff5c5c; }
        .agent-badge.incomplete { color: var(--amber); border: 1px solid var(--amber); }
    </style>

    <section class="agent-wrap">
        <div class="section-label reveal visible">{{ __('Agent Demo Label') }}</div>
        <h2 class="section-title reveal visible">{{ __('Agent Demo Title') }}</h2>
        <p class="section-desc reveal visible">{{ __('Agent Demo Desc') }}</p>

        <div class="agent-panel-label">{{ __('Agent Select Case') }}</div>
        <div class="agent-tickets" id="agentTickets">
            <button class="agent-ticket" data-case="A">
                <span class="t-id">CASO A</span>
                <span class="t-name">{{ __('Agent Case A Label') }}</span>
                <span class="t-desc">{{ __('Agent Case A Desc') }}</span>
            </button>
            <button class="agent-ticket" data-case="B">
                <span class="t-id">CASO B</span>
                <span class="t-name">{{ __('Agent Case B Label') }}</span>
                <span class="t-desc">{{ __('Agent Case B Desc') }}</span>
            </button>
        </div>

        <div class="agent-panel-label">{{ __('Agent Plan Label') }}</div>
        <div class="agent-flow" id="agentFlow"></div>

        <div class="agent-panel-label">{{ __('Agent Log Label') }}</div>
        <div class="agent-terminal" id="agentTerminal"></div>

        <div id="agentBadgeWrap"></div>
    </section>

    <script>
        const I18N = {
            running:    @json(__('Agent Running')),
            decision:   @json(__('Agent Decision')),
            goal:       @json(__('Agent Goal')),
            approved:   @json(__('Agent Outcome Approved')),
            rejected:   @json(__('Agent Outcome Rejected')),
            incomplete: @json(__('Agent Outcome Incomplete')),
            connError:  @json(__('Agent ConnError')),
        };
        const LANG = document.documentElement.lang.substring(0, 2);

        const tickets  = document.getElementById('agentTickets');
        const flow     = document.getElementById('agentFlow');
        const terminal = document.getElementById('agentTerminal');
        const badgeWrap = document.getElementById('agentBadgeWrap');
        let busy = false;

        const sleep = ms => new Promise(r => setTimeout(r, ms));

        function escapeHtml(t) {
            return String(t).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }
        function jsonInline(obj) {
            return escapeHtml(JSON.stringify(obj));
        }
        function addLine(pfxClass, pfx, body) {
            const div = document.createElement('div');
            div.className = 'ln';
            div.innerHTML = `<span class="${pfxClass}">[${pfx}]</span> ${body}`;
            terminal.appendChild(div);
            terminal.scrollTop = terminal.scrollHeight;
        }
        function addArrow() {
            if (!flow.children.length) return;
            const a = document.createElement('span');
            a.className = 'flow-arrow';
            a.textContent = '→';
            flow.appendChild(a);
        }
        function addNode(cssClass, label, title) {
            addArrow();
            const node = document.createElement('div');
            node.className = `flow-node ${cssClass}`;
            node.innerHTML = `<span class="n-lbl">${escapeHtml(label)}</span>${escapeHtml(title)}`;
            flow.appendChild(node);
            requestAnimationFrame(() => node.classList.add('show'));
            return node;
        }

        async function replayTrace(trace) {
            flow.innerHTML = '';
            terminal.innerHTML = '';
            badgeWrap.innerHTML = '';

            addNode('goal show', I18N.goal, '🎯 ' + trace.objective.slice(0, 60) + (trace.objective.length > 60 ? '…' : ''));
            await sleep(500);

            let lastToolNode = null;
            for (const step of trace.steps) {
                if (step.type === 'thinking') {
                    addLine('pfx-agent', 'agent', escapeHtml(step.text));
                } else if (step.type === 'tool_call') {
                    addLine('pfx-tool', 'tool', `→ ${escapeHtml(step.tool)}(<span class="json">${jsonInline(step.input)}</span>)`);
                    lastToolNode = addNode('running', 'herramienta', '⚙ ' + step.tool);
                } else if (step.type === 'tool_result') {
                    addLine('pfx-res', '↩', `<span class="json">${jsonInline(step.output)}</span>`);
                    if (lastToolNode) { lastToolNode.classList.remove('running'); lastToolNode.classList.add('done'); }
                } else if (step.type === 'final_decision') {
                    const reject = step.outcome === 'reembolso_rechazado';
                    addNode(reject ? 'reject' : 'done', I18N.decision, (reject ? '⛔ ' : '✓ ') + I18N.decision);
                    addLine('pfx-dec', 'decisión', escapeHtml(step.text));
                }
                await sleep(750);
            }

            const map = { reembolso_aprobado: ['approved', I18N.approved], reembolso_rechazado: ['rejected', I18N.rejected], incompleto: ['incomplete', I18N.incomplete] };
            const [cls, label] = map[trace.outcome] || map.incompleto;
            badgeWrap.innerHTML = `<span class="agent-badge ${cls}">${escapeHtml(label)}</span>`;
        }

        async function runCase(caseId, button) {
            if (busy) return;
            busy = true;
            [...tickets.children].forEach(b => b.disabled = true);
            tickets.querySelectorAll('.agent-ticket').forEach(b => b.classList.remove('active'));
            button.classList.add('active');

            flow.innerHTML = '';
            badgeWrap.innerHTML = '';
            terminal.innerHTML = '';
            addLine('pfx-agent', 'sys', escapeHtml(I18N.running));

            try {
                const res = await fetch('/api/agent-demo/run', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ case: caseId, lang: LANG }),
                });
                const data = await res.json();
                if (!res.ok) {
                    terminal.innerHTML = '';
                    addLine('pfx-err', 'error', escapeHtml(data.error || I18N.connError));
                } else {
                    await replayTrace(data);
                }
            } catch (e) {
                terminal.innerHTML = '';
                addLine('pfx-err', 'error', escapeHtml(I18N.connError));
                console.error(e);
            }

            [...tickets.children].forEach(b => b.disabled = false);
            busy = false;
        }

        tickets.querySelectorAll('.agent-ticket').forEach(btn => {
            btn.addEventListener('click', () => runCase(btn.dataset.case, btn));
        });
    </script>

</x-layouts.layout-terminal>
```

- [ ] **Step 2: Verify the page renders and the controller feature test passes**

Run: `php artisan test --filter=AgentDemoControllerTest`
Expected: PASS (4 tests, including `it_serves_the_demo_page`).

- [ ] **Step 3: Commit**

```bash
git add resources/views/agent-demo.blade.php
git commit -m "feat(agent): add agent demo view with flow diagram and terminal replay"
```

---

## Task 12: Link the demo from the home page + final verification

**Files:**
- Modify: `resources/views/components/layouts/partials/navigation-terminal.blade.php`

- [ ] **Step 1: Inspect the nav partial**

Run: `php artisan tinker --execute="echo file_get_contents(resource_path('views/components/layouts/partials/navigation-terminal.blade.php'));"`
Identify the `.nav-links` block containing the existing anchors (e.g. services / portfolio links).

- [ ] **Step 2: Add a nav link to the demo**

Inside the `.nav-links` container, add an anchor alongside the existing links (use the current locale for the URL):

```blade
<a href="/{{ app()->getLocale() }}/agent-demo">{{ __('Agent Demo Title') }}</a>
```

- [ ] **Step 3: Run the full test suite**

Run: `php artisan test`
Expected: PASS — all new tests plus the pre-existing suite green.

- [ ] **Step 4: Manual smoke test**

Run: `php artisan serve` and open `http://127.0.0.1:8000/es/agent-demo`. Click "Caso A" → flow nodes light up and the terminal streams the reasoning ending in REEMBOLSO APROBADO. Click "Caso B" → ends in REEMBOLSO RECHAZADO. (Requires a valid `ANTHROPIC_API_KEY` in `.env`.)

- [ ] **Step 5: Commit**

```bash
git add resources/views/components/layouts/partials/navigation-terminal.blade.php
git commit -m "feat(agent): link agent demo from terminal navigation"
```

---

## Post-Implementation Notes

- **Deploy:** push to `main`; the CI deploys to Lightsail. Run `php artisan migrate` on the server to create `agent_runs`.
- **Env:** reuses the existing `ANTHROPIC_API_KEY`. No new dependencies.
- **Model:** defaults to `claude-haiku-4-5`. If the reasoning looks too terse for the interview, bump `AnthropicService::MODEL` to a Sonnet model — no other change needed.
