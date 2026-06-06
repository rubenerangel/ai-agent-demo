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
