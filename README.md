# AI Agent Demo — Tool-calling agent (Laravel + Anthropic)

An interactive demo of a **real AI agent** that resolves an e-commerce refund claim by
autonomously deciding which tools to call (function calling) against the Anthropic
Messages API, and replays its step-by-step reasoning in the browser.

> Curated source extract from a larger private Laravel application. This repository
> contains only the agent feature (source, tests and design docs) so the code can be
> shared without exposing the rest of the codebase. It is meant to be read as a code
> sample, not booted standalone (it expects a host Laravel 10 app — see *Integration*).

## What it demonstrates

- **Autonomous tool use:** the LLM decides *which* tool to call and *in what order* —
  there is no hard-coded `if/else` flow. The same agent reaches **different outcomes**
  for different cases purely from the data the tools return.
- **Multi-step agent loop** with a safety cap (reason → call tool → read result →
  reason → … → decide), implemented as a testable orchestrator.
- **Run-then-replay** UX: the backend runs the full loop and returns a structured
  *trace*; the frontend animates it (flow diagram + terminal log).
- **Production concerns:** prompt caching, request throttling, run logging, i18n,
  graceful API-error handling, and a unit/feature test suite.

## The scenario

A marketplace (Mercado Libre–style) refund agent with three simulated tools:

| Tool (`name` sent to the LLM) | Purpose |
|---|---|
| `consultar_estado_envio`    | look up shipment status by tracking id |
| `verificar_historial_pagos` | look up the amount the customer paid |
| `emitir_reembolso`          | actually issue the refund |

Two preset cases produce **divergent, genuine** decisions:

- **Case A (#9923):** package stolen in logistics → agent verifies shipment + payment,
  calls `emitir_reembolso` → **refund approved**.
- **Case B (#7710):** package delivered & signed for → agent verifies and **rejects**
  the refund, *without* calling `emitir_reembolso`.

## Architecture

```
AgentDemoController ──▶ AgentRunner ──▶ AnthropicService::chatWithTools  (Anthropic API)
                          │
                          ├──▶ ToolRegistry ──▶ AgentTool (interface)
                          │                       ├─ CheckShipmentStatusTool  → "consultar_estado_envio"
                          │                       ├─ CheckPaymentHistoryTool  → "verificar_historial_pagos"
                          │                       └─ IssueRefundTool          → "emitir_reembolso"
                          └──▶ ScenarioRepository  (objective + canned fixtures per case)

AgentRunner builds an AgentTrace (ordered steps) → JSON → the Blade view replays it.
```

Design principles: constructor **Dependency Injection** everywhere (the loop is unit-tested
by mocking `AnthropicService`), **SRP** (each tool / the runner / the trace have one job),
**DRY**, and **YAGNI** (deliberately scoped to one scenario).

### Key files

| File | Responsibility |
|---|---|
| [`app/Services/Agent/AgentRunner.php`](app/Services/Agent/AgentRunner.php) | The tool-use loop (the heart). |
| [`app/Services/Agent/AgentTrace.php`](app/Services/Agent/AgentTrace.php) | Ordered, serializable record of the run + outcome. |
| [`app/Services/Agent/Contracts/AgentTool.php`](app/Services/Agent/Contracts/AgentTool.php) | Tool contract (`name`/`description`/`inputSchema`/`execute`). |
| [`app/Services/Agent/Tools/`](app/Services/Agent/Tools) | The three simulated tools. |
| [`app/Services/Agent/ToolRegistry.php`](app/Services/Agent/ToolRegistry.php) | Builds the Anthropic `tools` payload + resolves tools by name. |
| [`app/Services/Agent/ScenarioRepository.php`](app/Services/Agent/ScenarioRepository.php) | The two preset cases (objective + fixtures). |
| [`app/Services/AnthropicService.php`](app/Services/AnthropicService.php) | Thin Anthropic client; `chatWithTools()` adds tools + prompt caching. |
| [`app/Http/Controllers/AgentDemoController.php`](app/Http/Controllers/AgentDemoController.php) | HTTP layer + the system prompt / refund policy. |
| [`resources/views/agent-demo.blade.php`](resources/views/agent-demo.blade.php) | Flow-diagram + terminal replay UI. |

### The trace contract (JSON returned to the browser)

```json
{
  "objective": "Resolve case #9923 ...",
  "steps": [
    {"type":"thinking",       "text":"..."},
    {"type":"tool_call",      "tool":"consultar_estado_envio", "input":{...}},
    {"type":"tool_result",    "tool":"consultar_estado_envio", "output":{...}},
    {"type":"final_decision", "text":"...", "outcome":"reembolso_aprobado"}
  ],
  "stop_reason":"end_turn",
  "outcome":"reembolso_aprobado"
}
```

## Running the tests

The suite covers the loop, the iteration cap, tool dispatch, validation (422),
API-failure handling (503), and persistence. From a host Laravel app:

```bash
php artisan test --filter="AgentRunner|AgentTrace|ScenarioRepository|Tools|ToolRegistry|AnthropicServiceTools|AgentRun|AgentDemo"
```

Unit tests mock the Anthropic client (no network); feature tests use `Http::fake()`.

## Integration (how it wires into a host Laravel 10 app)

The new code lives under `app/Services/Agent`, plus a controller, a model and a migration.
Four small touch-points connect it to a host app:

**1. Bind the tool registry** — `app/Providers/AppServiceProvider.php` `register()`:

```php
$this->app->singleton(ToolRegistry::class, fn () => new ToolRegistry([
    new CheckShipmentStatusTool(),
    new CheckPaymentHistoryTool(),
    new IssueRefundTool(),
]));
```

**2. Routes** — a page route and the JSON endpoint:

```php
// routes/web.php  (inside a {lang} group)
Route::get('/agent-demo', [AgentDemoController::class, 'show'])->name('agent.demo');

// routes/api.php
Route::post('/agent-demo/run', [AgentDemoController::class, 'run'])->middleware('throttle:10,1');
```

**3. Config** — `config/services.php`:

```php
'anthropic' => ['key' => env('ANTHROPIC_API_KEY')],
```

**4. The view** extends a host `layout-terminal` component and uses `__()` translation
keys (`Agent Demo Title`, `Agent Running`, `Agent Outcome Approved`, …). Swap the layout
for your own and provide the strings.

## Notes

- The tools are intentionally **simulated** (they return canned fixtures per case) so the
  demo is deterministic and free of external systems — but the agent's *decisions* are
  100% real, made by the model from the tool outputs.
- Model is configurable in `AnthropicService` (defaults to a fast Claude model). A more
  capable model improves multi-step adherence.

## License

MIT — see [LICENSE](LICENSE).
