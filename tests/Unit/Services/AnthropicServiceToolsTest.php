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
            return isset($request['tools'])
                && $request['tools'][0]['name'] === 'consultar_estado_envio'
                && $request['tools'][0]['cache_control']['type'] === 'ephemeral'
                && $request['system'][0]['cache_control']['type'] === 'ephemeral';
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
