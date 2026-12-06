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

    public function test_no_mcp_or_oauth_route_is_registered_when_flag_is_off(): void
    {
        foreach ([
            'passport.token', 'passport.authorizations.authorize', 'passport.authorizations.approve', 'passport.authorizations.deny',
            'passport.device', 'passport.clients.index', 'passport.token.refresh', 'login',
            'mcp.oauth.protected-resource', 'mcp.oauth.authorization-server', 'mcp.oauth.protected-resource.nested',
        ] as $name) {
            $this->assertFalse(\Illuminate\Support\Facades\Route::has($name), $name);
        }

        foreach (\Illuminate\Support\Facades\Route::getRoutes()->getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('#^(oauth|mcp|\\.well-known)#', $route->uri(), $route->uri());
        }

        $this->postJson('/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['https://claude.ai/cb']])->assertNotFound();
        $this->getJson('/.well-known/oauth-protected-resource')->assertNotFound();
        $this->getJson('/oauth/authorize')->assertNotFound();
        $this->postJson('/oauth/token')->assertNotFound();
        $this->get('/mcp/login')->assertNotFound();
    }
}
