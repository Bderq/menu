<?php

namespace Tests\Feature\Mcp;

use App\Models\User;

class McpAuthTest extends McpTestCase
{
    private function rpc(string $method, array $params = [], array $headers = [])
    {
        return $this->withHeaders($headers)->postJson('/mcp/admin', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
        ]);
    }

    private function bearer(User $user, array $abilities = ['mcp:admin']): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('mcp-admin', $abilities)->plainTextToken];
    }

    public function test_no_token_is_401(): void
    {
        $this->rpc('tools/list')->assertStatus(401);
    }

    public function test_no_token_is_401_even_without_json_accept_header(): void
    {
        $this->call('POST', '/mcp/admin', [], [], [], [], '{}')->assertStatus(401);
    }

    public function test_token_for_email_outside_allowlist_is_403(): void
    {
        $admin = $this->admin('admin@example.test');
        $other = User::factory()->create(['email' => 'someone@example.test']);

        $this->rpc('tools/list', [], $this->bearer($other))->assertStatus(403);
        $this->app['auth']->forgetGuards(); // aynı süreçte önceki isteğin kullanıcısı taşınmasın
        $this->rpc('tools/list', [], $this->bearer($admin))->assertOk();
    }

    public function test_token_without_mcp_ability_is_403(): void
    {
        $admin = $this->admin();

        $this->rpc('tools/list', [], $this->bearer($admin, ['something:else']))->assertStatus(403);
    }

    public function test_session_authenticated_user_without_token_is_rejected(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(403);
    }

    public function test_empty_allowlist_allows_every_panel_user(): void
    {
        $user = User::factory()->create(['email' => 'a@example.test']);
        config(['mcp_admin.allowed_emails' => []]);

        $this->rpc('tools/list', [], $this->bearer($user))->assertOk();
    }

    public function test_non_empty_allowlist_restricts_even_panel_users(): void
    {
        $inList = User::factory()->create(['email' => 'in@example.test']);
        $outList = User::factory()->create(['email' => 'out@example.test']);
        $inHeaders = $this->bearer($inList);
        $outHeaders = $this->bearer($outList);
        config(['mcp_admin.allowed_emails' => ['in@example.test']]);

        $this->rpc('tools/list', [], $outHeaders)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->rpc('tools/list', [], $inHeaders)->assertOk();
    }

    public function test_initialize_and_tools_list_smoke(): void
    {
        $headers = $this->bearer($this->admin());

        $init = $this->rpc('initialize', [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [],
            'clientInfo' => ['name' => 'test', 'version' => '1'],
        ], $headers);
        $init->assertOk()->assertJsonPath('result.serverInfo.name', 'QR Menü Yönetici');

        $list = $this->rpc('tools/list', [], $headers);
        $list->assertOk();
        $names = collect($list->json('result.tools'))->pluck('name')->all();

        $this->assertEqualsCanonicalizing([
            'search_products', 'get_product', 'list_categories', 'list_stores', 'list_inactive_products',
            'list_recent_changes', 'set_product_status', 'set_price', 'bulk_adjust_price', 'revert_change',
        ], $names);
    }

    public function test_revoked_token_stops_working(): void
    {
        $admin = $this->admin();
        $headers = $this->bearer($admin);
        $this->rpc('tools/list', [], $headers)->assertOk();

        $this->artisan('mcp:revoke', ['email' => 'admin@example.test'])->assertSuccessful();
        $this->app['auth']->forgetGuards();

        $this->rpc('tools/list', [], $headers)->assertStatus(401);
    }

    public function test_mcp_token_command_respects_allowlist(): void
    {
        $this->admin('admin@example.test');
        User::factory()->create(['email' => 'rogue@example.test']);

        config(['mcp_admin.allowed_emails' => ['admin@example.test']]);
        $this->artisan('mcp:token', ['email' => 'rogue@example.test'])->assertFailed();
        $this->artisan('mcp:token', ['email' => 'admin@example.test'])->assertSuccessful();
        $this->assertSame(1, \DB::table('personal_access_tokens')->count());
    }
}
