<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\AdminServer;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Testing\TestResponse;
use Tests\TestCase;

abstract class McpTestCase extends TestCase
{
    use RefreshDatabase;

    /** routes/ai.php uygulama açılırken okunur; bayrak createApplication'dan ÖNCE verilmeli. */
    protected bool $mcpEnabled = true;

    public function createApplication()
    {
        $this->setFlag($this->mcpEnabled ? 'true' : 'false');

        return parent::createApplication();
    }

    /** @var array{private: string, public: string}|null */
    private static ?array $oauthKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Passport imzalama anahtarları: canlı storage'a dokunmadan yalnızca bellekte üretilir.
        if (self::$oauthKeys === null) {
            $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($res, $private);
            self::$oauthKeys = ['private' => $private, 'public' => openssl_pkey_get_details($res)['key']];
        }

        config(['passport.private_key' => self::$oauthKeys['private'], 'passport.public_key' => self::$oauthKeys['public']]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        putenv('MCP_ADMIN_ENABLED');
        unset($_ENV['MCP_ADMIN_ENABLED'], $_SERVER['MCP_ADMIN_ENABLED']);
    }

    private function setFlag(string $value): void
    {
        putenv("MCP_ADMIN_ENABLED={$value}");
        $_ENV['MCP_ADMIN_ENABLED'] = $value;
        $_SERVER['MCP_ADMIN_ENABLED'] = $value;
    }

    protected function admin(string $email = 'admin@example.test'): User
    {
        config(['mcp_admin.allowed_emails' => [strtolower($email)]]);

        return User::firstOrCreate(['email' => $email], ['name' => 'Yönetici', 'password' => 'secret-pass-123']);
    }

    /** @return array{text: string, error: bool} */
    protected function callTool(User $user, string $tool, array $args = []): array
    {
        /** @var TestResponse $r */
        $r = AdminServer::actingAs($user)->tool($tool, $args);

        $errors = (fn () => $this->errors())->call($r);
        $content = (fn () => $this->content())->call($r);

        return ['text' => implode("\n", $content), 'error' => $errors !== []];
    }

    protected function tokenFrom(string $text): string
    {
        $this->assertMatchesRegularExpression('/confirmation_token: `([A-Za-z0-9]{40})`/', $text);
        preg_match('/confirmation_token: `([A-Za-z0-9]{40})`/', $text, $m);

        return $m[1];
    }

    /** Önizle + onayla; uygulama sonucunu döner. */
    protected function previewAndApply(User $user, string $tool, array $args): array
    {
        $preview = $this->callTool($user, $tool, $args);
        $this->assertFalse($preview['error'], $preview['text']);

        return $this->callTool($user, $tool, $args + ['confirmation_token' => $this->tokenFrom($preview['text'])]);
    }

    protected function batchIdFrom(string $text): string
    {
        $this->assertMatchesRegularExpression('/batch_id: `([0-9a-f-]{36})`/', $text);
        preg_match('/batch_id: `([0-9a-f-]{36})`/', $text, $m);

        return $m[1];
    }

    // ---- veri kurulumu ----

    protected function store(string $slug, ?string $name = null): Store
    {
        return Store::create(['name' => $name ?? ucfirst($slug), 'slug' => $slug, 'theme_color' => '#ffb000']);
    }

    protected function category(string $name, ?Category $parent = null): Category
    {
        return Category::create([
            'name' => $name, 'slug' => str($name)->slug().'-'.uniqid(), 'type' => 'food',
            'sort_order' => 0, 'parent_id' => $parent?->id,
        ]);
    }

    protected function product(string $name, ?Category $category = null): Product
    {
        return Product::create(['name' => $name, 'category_id' => $category?->id, 'sort_order' => 0, 'is_active' => true]);
    }

    protected function attach(Product $p, Store $s, bool $active = true): StoreProduct
    {
        return StoreProduct::create(['store_id' => $s->id, 'product_id' => $p->id, 'is_active' => $active, 'sort_order' => 1]);
    }

    protected function portion(Product $p, Store $s, string $name, float|string $price, bool $active = true): StoreProductPortion
    {
        return StoreProductPortion::create([
            'store_id' => $s->id, 'product_id' => $p->id, 'name' => $name, 'price' => $price, 'is_active' => $active, 'sort_order' => 0,
        ]);
    }

    /** Ürünü mağazaya bağla + "Standart" porsiyon fiyatı ver. */
    protected function sell(Product $p, Store $s, float|string $price, bool $active = true): StoreProductPortion
    {
        $this->attach($p, $s, $active);

        return $this->portion($p, $s, 'Standart', $price);
    }

    /** @return array<string, int> */
    protected function counts(): array
    {
        $out = [];
        foreach (['products', 'stores', 'categories', 'store_products', 'store_product_portions', 'campaigns', 'campaign_items'] as $t) {
            $out[$t] = DB::table($t)->count();
        }

        return $out;
    }

    protected function priceOf(StoreProductPortion $p): string
    {
        return number_format((float) $p->fresh()->price, 2, '.', '');
    }
}
