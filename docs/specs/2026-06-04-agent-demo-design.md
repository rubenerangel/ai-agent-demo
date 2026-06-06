# Diseño — Demo interactiva de Agente de IA (caso reembolso Mercado Libre)

- **Fecha:** 2026-06-04
- **Autor:** Rubén Rangel
- **Rama destino:** `main` (deploy con CI actual)

## 1. Objetivo

Construir una página dedicada en el portfolio que **simula gráficamente, paso a paso y en vivo**, cómo un Agente de IA real resuelve un problema de negocio usando *tool-calling* (function calling) y un loop de decisión multi-paso.

El caso elegido: **resolución de un reclamo de reembolso en un e-commerce tipo Mercado Libre**. El agente recibe un objetivo, decide dinámicamente qué herramientas usar (consultar envío, verificar pago, emitir reembolso) y llega a una decisión que **varía según los datos** de cada caso.

Propósito: demostrar "AI Engineering" real (no scripteado) en una entrevista técnica con Mercado Libre.

## 2. Decisiones tomadas (brainstorming)

| Decisión | Elección |
|---|---|
| Motor del agente | **Agente REAL**: tool-calling genuino contra la API de Anthropic. Las herramientas devuelven datos simulados, pero el LLM decide qué llamar y en qué orden. |
| Escenario | **Solo reembolso ML** (una primera versión enfocada y pulida). |
| Ubicación | **Ruta nueva** `GET /{lang}/agent-demo`, reutilizando el layout terminal. |
| Interacción | **Casos predefinidos con desenlaces distintos** (Caso A aprueba, Caso B rechaza) → prueba contundente de que el agente decide de verdad. |
| Transporte | **Run-then-replay**: el backend ejecuta todo el loop y devuelve una traza estructurada; el frontend la reproduce animada con ritmo controlado. |
| Layout | **Diagrama de flujo (macro) arriba + stream de terminal (micro) abajo.** |
| Naming | Clases PHP en **inglés**; el `name()` de cada herramienta (visible para la API y en pantalla) en **español**. |
| Logging | **Sí** — tabla `agent_runs`. |
| Caching | **Prompt caching de Anthropic** (prefijo system + tools) sí; cachear la traza completa, no. |

## 3. Arquitectura backend

```
AgentDemoController ──▶ AgentRunner ──▶ AnthropicService (extendido)
                          │
                          ├──▶ ToolRegistry ──▶ AgentTool (interface)
                          │                       ├─ CheckShipmentStatusTool   → name() "consultar_estado_envio"
                          │                       ├─ CheckPaymentHistoryTool   → name() "verificar_historial_pagos"
                          │                       └─ IssueRefundTool           → name() "emitir_reembolso"
                          └──▶ ScenarioRepository (objetivo + fixtures por caso)
```

### 3.1 `AnthropicService` (extender, sin romper lo existente)

- Añadir `chatWithTools(string $systemPrompt, array $messages, array $tools): array` que devuelve la respuesta cruda decodificada (bloques `content` + `stop_reason` + `usage`).
- Extraer el armado de headers + POST a un método privado `request(array $payload)` reutilizado por `chat()` y `chatWithTools()` (**DRY**).
- Activar **prompt caching**: marcar `cache_control: {type:"ephemeral"}` en el último bloque del `system` y en la definición de `tools`, para que el prefijo estático se cachee a lo largo de las 3-4 llamadas del loop.
- Modelo configurable; por defecto el mismo `claude-haiku-4-5` (soporta tools, barato).

### 3.2 `AgentTool` (interface — Interface Segregation)

```php
interface AgentTool
{
    public function name(): string;            // p.ej. "consultar_estado_envio"
    public function description(): string;     // descripción que lee el LLM
    public function inputSchema(): array;       // JSON schema de los parámetros
    public function execute(array $input, ScenarioContext $context): array;
}
```

- Tres implementaciones, una por acción (**SRP**): `CheckShipmentStatusTool`, `CheckPaymentHistoryTool`, `IssueRefundTool`.
- Cada `execute()` lee el *fixture* del caso activo desde `ScenarioContext` → dato determinista por caso. El agente sigue decidiendo libremente **cuál** llamar y en **qué orden**.

### 3.3 `ToolRegistry`

- Recibe la colección de `AgentTool` (inyectada). Expone:
  - `toAnthropicPayload(): array` — arma el array `tools` para la API a partir de `name()/description()/inputSchema()`.
  - `get(string $name): AgentTool` — resuelve la herramienta a ejecutar.

### 3.4 `AgentRunner` (corazón — orquestación del loop)

- Inyecta `AnthropicService` y `ToolRegistry` por constructor.
- `run(string $objective, ScenarioContext $context): AgentTrace`:
  1. Construye `messages` con el objetivo como primer mensaje de usuario.
  2. Llama `chatWithTools()`.
  3. Si `stop_reason == "tool_use"`: registra los bloques `thinking`/`tool_call`, ejecuta cada herramienta vía registry, registra `tool_result`, agrega los bloques `assistant` + `tool_result` a `messages`, y repite.
  4. Si `stop_reason == "end_turn"`: registra `final_decision` y termina.
  5. **Tope de iteraciones = 6** (anti-loop infinito). Si se alcanza → `outcome: "incompleto"`.
- Devuelve un `AgentTrace`.

### 3.5 `ScenarioRepository`

- Define los casos predefinidos. Cada caso: `id`, `objective` (localizado), y `fixtures` (lo que cada herramienta devolverá).

| Caso | Situación | Fixtures | Decisión esperada del agente |
|---|---|---|---|
| **A** (#9923) | "Mi paquete no llegó" | envío: `robado_en_logistica`; pago: `$50 USD` | **Aprueba** reembolso de $50 |
| **B** (#7710) | "Quiero reembolso" | envío: `entregado`, firmado por el cliente; pago: `$30 USD` | **Rechaza** y explica por qué |

> La decisión NO está hardcodeada: emerge del razonamiento del LLM sobre los fixtures + las políticas en el system prompt.

## 4. Contrato `AgentTrace` (JSON al frontend)

```json
{
  "objective": "Resolver el caso #9923: el cliente reporta que su paquete no llegó.",
  "steps": [
    {"type":"thinking",       "text":"Primero necesito ubicar el paquete."},
    {"type":"tool_call",      "tool":"consultar_estado_envio", "input":{"tracking_id":"ML-77-9923"}},
    {"type":"tool_result",    "tool":"consultar_estado_envio", "output":{"estado":"robado_en_logistica","entregado":false}},
    {"type":"thinking",       "text":"Se perdió y no es culpa del cliente. Verifico el pago."},
    {"type":"tool_call",      "tool":"verificar_historial_pagos", "input":{"user_id":9923}},
    {"type":"tool_result",    "tool":"verificar_historial_pagos", "output":{"pagado":"50.00","moneda":"USD"}},
    {"type":"tool_call",      "tool":"emitir_reembolso", "input":{"user_id":9923,"monto":"50.00"}},
    {"type":"tool_result",    "tool":"emitir_reembolso", "output":{"status":"ok","ref":"RFND-001"}},
    {"type":"final_decision", "text":"Procede el reembolso de $50 USD.", "outcome":"reembolso_aprobado"}
  ],
  "stop_reason":"end_turn"
}
```

Tipos de paso: `thinking` · `tool_call` · `tool_result` · `final_decision`.
`outcome` ∈ `{reembolso_aprobado, reembolso_rechazado, incompleto}`.

## 5. Rutas y controlador

- `GET /{lang}/agent-demo` → `AgentDemoController@show` (vista terminal). Enlazada desde el home.
- `POST /api/agent-demo/run` → `AgentDemoController@run`:
  - Valida `case ∈ {A,B}` (422 si no) y `lang ∈ {en,es}`.
  - Carga el escenario, corre `AgentRunner`, persiste en `agent_runs`, devuelve el `AgentTrace`.
  - Middleware `throttle:10,1` (igual que `/ai-chat`).

## 6. Frontend

- Vista `resources/views/agent-demo.blade.php` con `<x-layouts.layout-terminal>`.
- **Diagrama de flujo (arriba)**: nodos horizontales que se agregan/activan conforme la traza avanza (objetivo → herramientas con estado ✓/⟳ → decisión).
- **Stream de terminal (abajo)**: log que escribe razonamiento, `tool_call` (con JSON de params) y `tool_result` (con JSON de salida).
- JS `replayTrace(trace)`: itera los pasos con ritmo (constantes de delay) y va pintando ambas vistas. Reutiliza el CSS terminal existente; se añade CSS del diagrama.
- i18n con `__()` (es/en). El texto de razonamiento llega en el idioma del usuario (instrucción de idioma en el system prompt, igual que `AiChatController`).
- Selector de los 2 casos como "tickets" clicables.

## 7. Persistencia

- Migración `agent_runs`: `id`, `case` (string), `lang` (string), `outcome` (string), `trace` (json/text), `timestamps`.
- Modelo `AgentRun` (patrón de `AiQuestion`). Se inserta tras cada corrida exitosa.

## 8. Manejo de errores

- Fallo de API → `AgentRunner`/`AnthropicService` lanza `RuntimeException` → controller responde **503** con mensaje localizado → el frontend pinta una línea `[error]` en el terminal.
- Tope de iteraciones alcanzado → traza con `outcome: "incompleto"` y mensaje claro.
- `case` inválido → **422**.

## 9. Testing (según `docs/practices-testing.md`)

**Unit (muchos — `#[Group('unit')]`, Mockery, AAA, `Mockery::close()`):**
- `AgentRunnerTest`: con `AnthropicService` y `ToolRegistry` mockeados —
  - ejecuta una herramienta cuando `stop_reason=tool_use` y arma la traza correcta;
  - encadena múltiples herramientas hasta `end_turn`;
  - respeta el tope de iteraciones (→ `incompleto`);
  - propaga `RuntimeException` si la API falla.
- `*ToolTest`: cada herramienta devuelve el fixture correcto para un `ScenarioContext` dado.
- `ScenarioRepositoryTest`: devuelve los casos A y B con sus objetivos y fixtures.
- `ToolRegistryTest`: arma el payload de tools y resuelve por nombre.

**Feature (pocos — `#[Group('feature')]`):**
- `AgentDemoEndpointTest` con `Http::fake()`:
  - `POST /api/agent-demo/run {case:"A"}` → 200 con traza esperada y `outcome=reembolso_aprobado`;
  - `case` inválido → 422;
  - fallo de API → 503.

## 10. Fuera de alcance (YAGNI)

- Segundo escenario (auditoría de código).
- Input de texto libre.
- Subdominio / DNS / SSL aparte.
- Cacheo de la traza completa.
- Streaming SSE / polling.

## 11. Configuración / despliegue

- Sin nuevas dependencias (usa `Http` client de Laravel ya presente).
- Requiere `ANTHROPIC_API_KEY` (ya configurada para el chat actual).
- Deploy por el CI existente a Lightsail; correr migración `agent_runs`.
