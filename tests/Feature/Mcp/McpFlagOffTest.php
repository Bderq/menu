<?php

namespace Tests\Feature\Mcp;

class McpFlagOffTest extends McpTestCase
{
    protected bool $mcpEnabled = false;

    public function test_endpoint_does_not_exist_when_flag_is_off(): void
    {
        $admin = $this->admin();
        $token = $admin->createToken('mcp-admin', ['mcp:admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertNotFound();

        $this->getJson('/mcp/admin')->assertNotFound();
    }

    public function test_flag_defaults_to_false(): void
    {
        $this->assertFalse(config('mcp_admin.enabled'));
    }
}
