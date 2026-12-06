<?php

namespace Tests\Feature\Mcp;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class McpOAuthTest extends McpTestCase
{
    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private function registerClient(): string
    {
        $res = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]]);
        $res->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none');

        return (string) $res->json('client_id');
    }

    /** @return array{verifier: string, challenge: string} */
    private function pkce(): array
    {
        $verifier = bin2hex(random_bytes(32));

        return ['verifier' => $verifier, 'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
    }

    private function authorizeUrl(string $clientId, string $challenge, ?string $scope = 'mcp:use'): string
    {
        return '/oauth/authorize?'.http_build_query(array_filter([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT,
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'scope' => $scope,
        ]));
    }

    /** Tarayıcı akışının tamamı: onay ekranı -> onayla -> code -> token. Access token'ı döner. */
    private function oauthToken(User $user, ?string $scope = 'mcp:use'): string
    {
        $clientId = $this->registerClient();
        $pkce = $this->pkce();

        $page = $this->actingAs($user, 'web')->get($this->authorizeUrl($clientId, $pkce['challenge'], $scope));
        $page->assertOk();

        $session = $this->app['session']->all();
        $this->assertNotEmpty($session['authToken'] ?? null);

        $approve = $this->actingAs($user, 'web')->withSession(['authToken' => $session['authToken'], 'authRequest' => $session['authRequest']])
            ->post('/oauth/authorize', ['state' => 'xyz', 'client_id' => $clientId, 'auth_token' => $session['authToken']]);
        $approve->assertRedirect();

        $location = $approve->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT, $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('xyz', $q['state']);

        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT,
            'code' => $q['code'], 'code_verifier' => $pkce['verifier'],
        ]);
        $token->assertOk();

        return $token->json('access_token');
    }

    private function rpc(string $token, string $method = 'tools/list')
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) []]);
    }

    public function test_unauthorized_request_gets_401_with_oauth_discovery_header(): void
    {
        $res = $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

        $res->assertStatus(401);
        $this->assertStringContainsString('resource_metadata=', (string) $res->headers->get('WWW-Authenticate'));
        $this->assertStringContainsString('.well-known/oauth-protected-resource', (string) $res->headers->get('WWW-Authenticate'));
    }

    public function test_well_known_metadata_is_served(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp/admin')
            ->assertOk()->assertJsonPath('scopes_supported.0', 'mcp:use');

        $meta = $this->getJson('/.well-known/oauth-authorization-server/mcp/admin');
        $meta->assertOk()
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256')
            ->assertJsonPath('token_endpoint', url('/oauth/token'))
            ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
            ->assertJsonPath('registration_endpoint', url('/oauth/register'));
    }

    public function test_dynamic_client_registration_validates_input(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['not a url']])->assertStatus(400);
        $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->assertStatus(400);
        $this->registerClient();
    }

    public function test_guest_is_sent_to_filament_login_and_returns_to_authorize_afterwards(): void
    {
        $url = $this->authorizeUrl($this->registerClient(), $this->pkce()['challenge']);

        $res = $this->get($url);
        $res->assertRedirect(route('login'));
        $this->assertSame(url('/mcp/login'), route('login'));
        // Passport istenen adresi "intended" olarak oturuma yazar; Filament girişten sonra oraya döner.
        $intended = parse_url((string) session('url.intended'));
        parse_str($intended['query'], $got);
        parse_str(parse_url($url, PHP_URL_QUERY), $want);
        $this->assertSame('/oauth/authorize', $intended['path']);
        $this->assertEquals($want, $got);

        $this->get('/mcp/login')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_consent_screen_is_turkish_and_has_approve_and_deny(): void
    {
        $user = $this->admin();
        $page = $this->actingAs($user, 'web')->get($this->authorizeUrl($this->registerClient(), $this->pkce()['challenge']));

        $page->assertOk()
            ->assertSee("Claude'un QR menü yönetimine erişmesine izin ver", false)
            ->assertSee('Onayla')->assertSee('Reddet')->assertSee($user->email);
    }

    public function test_full_oauth_flow_then_mcp_tools_list_and_call(): void
    {
        $this->store('gorukle', 'Görükle');
        $token = $this->oauthToken($this->admin());

        $list = $this->rpc($token);
        $list->assertOk();
        $this->assertContains('set_price', collect($list->json('result.tools'))->pluck('name')->all());

        $this->app['auth']->forgetGuards();
        $call = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp/admin', [
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'list_stores', 'arguments' => (object) []],
        ]);
        $call->assertOk();
        $this->assertStringContainsString('Görükle', $call->json('result.content.0.text'));
    }

    public function test_denied_consent_returns_access_denied(): void
    {
        $user = $this->admin();
        $clientId = $this->registerClient();
        $this->actingAs($user, 'web')->get($this->authorizeUrl($clientId, $this->pkce()['challenge']))->assertOk();
        $session = $this->app['session']->all();

        $deny = $this->actingAs($user, 'web')->withSession(['authToken' => $session['authToken'], 'authRequest' => $session['authRequest']])
            ->delete('/oauth/authorize', ['state' => 'xyz', 'client_id' => $clientId, 'auth_token' => $session['authToken']]);

        $deny->assertRedirect();
        $this->assertStringContainsString('error=access_denied', $deny->headers->get('Location'));
    }

    public function test_oauth_token_without_mcp_scope_is_forbidden(): void
    {
        $token = $this->oauthToken($this->admin(), null);

        $this->rpc($token)->assertStatus(403);
    }

    public function test_garbage_bearer_is_401(): void
    {
        $this->rpc('not-a-real-token')->assertStatus(401);
    }

    public function test_allowlist_blocks_consent_screen_and_existing_oauth_tokens(): void
    {
        $user = $this->admin('admin@example.test');
        $outsider = User::factory()->create(['email' => 'other@example.test']);
        $token = $this->oauthToken($user);
        $this->rpc($token)->assertOk();

        config(['mcp_admin.allowed_emails' => ['someone-else@example.test']]);

        // Daha önce verilmiş OAuth token'ı artık geçmez...
        $this->rpc($token)->assertStatus(403);

        // ...ve liste dışı biri onay ekranını göremez.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $url = $this->authorizeUrl($this->registerClient(), $this->pkce()['challenge']); // istekten SONRA actingAs
        $this->actingAs($outsider, 'web')->get($url)->assertStatus(403);
    }

    public function test_empty_allowlist_lets_any_panel_user_complete_oauth(): void
    {
        config(['mcp_admin.allowed_emails' => []]);
        $token = $this->oauthToken(User::factory()->create(['email' => 'anyone@example.test']));

        $this->rpc($token)->assertOk();
    }

    public function test_oauth_routes_exist_when_flag_is_on(): void
    {
        foreach (['passport.token', 'passport.authorizations.authorize', 'passport.authorizations.approve', 'passport.authorizations.deny', 'login', 'mcp.oauth.protected-resource.nested'] as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
    }

    public function test_sanctum_personal_token_still_works_alongside_oauth(): void
    {
        $admin = $this->admin();
        $plain = $admin->createToken('mcp-admin', ['mcp:admin'])->plainTextToken;

        $this->rpc($plain)->assertOk();
    }
}
