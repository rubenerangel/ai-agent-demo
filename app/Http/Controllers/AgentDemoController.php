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
- You are fully autonomous and ALREADY HAVE the customer's user_id and tracking_id in the objective. NEVER ask the customer or any human for more information — you have tools to look everything up yourself. Begin by calling the tools immediately.
- Reason step by step. First locate the package with consultar_estado_envio, then verify the payment with verificar_historial_pagos if needed, then act.
- Use the tools; never invent tracking data or amounts.
- A verbal approval is NOT enough: to approve a refund you MUST actually call the emitir_reembolso tool. Only after the tool confirms it should you tell the customer it is done.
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
