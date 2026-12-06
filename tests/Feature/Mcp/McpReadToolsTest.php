<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\GetProduct;
use App\Mcp\Tools\ListCategories;
use App\Mcp\Tools\ListInactiveProducts;
use App\Mcp\Tools\ListStores;
use App\Mcp\Tools\SearchProducts;
use App\Models\Member;
use Illuminate\Support\Facades\Schema;

class McpReadToolsTest extends McpTestCase
{
    private function menu(): array
    {
        $a = $this->store('gorukle', 'Görükle');
        $b = $this->store('kampus', 'Kampüs');
        $main = $this->category('Yiyecek');
        $group = $this->category('Tatlılar', $main);
        $latte = $this->product('Latte', $group);
        $baklava = $this->product('Baklava', $group);
        $this->sell($latte, $a, 100);
        $this->sell($latte, $b, 110, active: false);
        $this->sell($baklava, $a, 80);

        return [$a, $b, $main, $group, $latte, $baklava];
    }

    public function test_search_by_name_category_store_and_status(): void
    {
        [, , $main, , $latte] = $this->menu();
        $admin = $this->admin();

        $byName = $this->callTool($admin, SearchProducts::class, ['query' => 'lat']);
        $this->assertStringContainsString('Latte', $byName['text']);
        $this->assertStringNotContainsString('Baklava', $byName['text']);
        $this->assertStringContainsString('100.00 TL', $byName['text']);

        $byCat = $this->callTool($admin, SearchProducts::class, ['category_id' => $main->id]);
        $this->assertStringContainsString('Baklava', $byCat['text']);

        $inactive = $this->callTool($admin, SearchProducts::class, ['status' => 'inactive']);
        $this->assertStringContainsString('Latte', $inactive['text']);
        $this->assertStringNotContainsString('Baklava', $inactive['text']);

        $byStore = $this->callTool($admin, SearchProducts::class, ['store' => 'kampus']);
        $this->assertStringContainsString('Latte', $byStore['text']);
        $this->assertStringNotContainsString('Baklava', $byStore['text']);

        $badStore = $this->callTool($admin, SearchProducts::class, ['store' => 'yok']);
        $this->assertTrue($badStore['error']);
    }

    public function test_search_limit_is_capped_at_50(): void
    {
        $a = $this->store('gorukle');
        foreach (range(1, 60) as $i) {
            $this->sell($this->product(sprintf('Urun %02d', $i)), $a, 10);
        }

        $r = $this->callTool($this->admin(), SearchProducts::class, ['limit' => 50, 'query' => 'Urun']);
        $this->assertStringContainsString('Toplam eşleşen: 60 · gösterilen: 50', $r['text']);

        $over = $this->callTool($this->admin(), SearchProducts::class, ['limit' => 500, 'query' => 'Urun']);
        $this->assertStringContainsString('gösterilen: 50', $over['text']);
    }

    public function test_get_product_shows_stores_portions_and_unknown_is_error(): void
    {
        [, , , , $latte] = $this->menu();
        $this->portion($latte, \App\Models\Store::where('slug', 'gorukle')->first(), 'Büyük', 130);

        $r = $this->callTool($this->admin(), GetProduct::class, ['product_id' => $latte->id]);

        $this->assertStringContainsString('Görükle', $r['text']);
        $this->assertStringContainsString('Kampüs', $r['text']);
        $this->assertStringContainsString('PASİF', $r['text']);
        $this->assertStringContainsString('Büyük', $r['text']);
        $this->assertStringContainsString('Aktif kampanya: yok', $r['text']);

        $this->assertTrue($this->callTool($this->admin(), GetProduct::class, ['product_id' => 99999])['error']);
    }

    public function test_list_categories_and_stores(): void
    {
        $this->menu();

        $cats = $this->callTool($this->admin(), ListCategories::class);
        $this->assertStringContainsString('Yiyecek', $cats['text']);
        $this->assertStringContainsString('Tatlılar', $cats['text']);
        $this->assertStringContainsString('2 ürün', $cats['text']);

        $stores = $this->callTool($this->admin(), ListStores::class);
        $this->assertStringContainsString('gorukle', $stores['text']);
        $this->assertStringContainsString('2 aktif ürün', $stores['text']); // Görükle: Latte + Baklava
        $this->assertStringContainsString('0 aktif ürün', $stores['text']); // Kampüs: Latte pasif
    }

    public function test_list_inactive_products(): void
    {
        $this->menu();

        $r = $this->callTool($this->admin(), ListInactiveProducts::class, ['store' => 'kampus']);
        $this->assertStringContainsString('Latte', $r['text']);

        $none = $this->callTool($this->admin(), ListInactiveProducts::class, ['store' => 'gorukle']);
        $this->assertStringContainsString('- yok', $none['text']);
    }

    public function test_read_tools_never_write(): void
    {
        $this->menu();
        $before = $this->counts();
        $admin = $this->admin();

        foreach ([[SearchProducts::class, []], [ListCategories::class, []], [ListStores::class, []], [ListInactiveProducts::class, []]] as [$tool, $args]) {
            $this->callTool($admin, $tool, $args);
        }

        $this->assertSame($before, $this->counts());
        $this->assertSame(0, \App\Models\McpAuditLog::count());
    }

    public function test_no_tool_exposes_member_personal_data(): void
    {
        $server = new \ReflectionClass(\App\Mcp\Servers\AdminServer::class);
        $tools = $server->getProperty('tools')->getDefaultValue();

        foreach ($tools as $class) {
            $source = file_get_contents((new \ReflectionClass($class))->getFileName());
            $this->assertStringNotContainsString('Member', $source, $class);
        }
        $this->assertTrue(class_exists(Member::class)); // üye modeli var ama araçlar ona dokunmaz
        $this->assertTrue(Schema::hasTable('members'));
    }
}
