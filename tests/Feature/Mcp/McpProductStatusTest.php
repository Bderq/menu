<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\SetProductStatus;
use App\Models\Product;
use App\Models\StoreProduct;

class McpProductStatusTest extends McpTestCase
{
    private function pivotActive($p, $s): ?bool
    {
        $row = StoreProduct::where('product_id', $p->id)->where('store_id', $s->id)->first();

        return $row ? (bool) $row->is_active : null;
    }

    public function test_deactivate_in_one_store_only(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $this->sell($p, $b, 100);
        $before = $this->counts();

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => false]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertFalse($this->pivotActive($p, $a));
        $this->assertTrue($this->pivotActive($p, $b));
        $this->assertSame($before, $this->counts()); // silme/ekleme yok
        $this->assertTrue((bool) Product::find($p->id)->is_active); // global bayrağa dokunulmaz
    }

    public function test_all_means_every_store_the_product_is_linked_to(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $c = $this->store('merkez'); // ürün bağlı değil
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $this->sell($p, $b, 100);

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['all'], 'active' => false]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertFalse($this->pivotActive($p, $a));
        $this->assertFalse($this->pivotActive($p, $b));
        $this->assertNull($this->pivotActive($p, $c));
        $this->assertStringContainsString('2 satır', $r['text']);
    }

    public function test_reactivate(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100, active: false);

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => true]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertTrue($this->pivotActive($p, $a));
    }

    public function test_portion_level_only_touches_that_portion(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $std = $this->sell($p, $a, 100);
        $big = $this->portion($p, $a, 'Büyük', 130);

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => false, 'portion' => ' büyük ']);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertFalse((bool) $big->fresh()->is_active);
        $this->assertTrue((bool) $std->fresh()->is_active);
        $this->assertTrue($this->pivotActive($p, $a)); // pivot dokunulmadı
    }

    public function test_unknown_portion_is_reported_not_created(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $before = $this->counts();

        $r = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => false, 'portion' => 'Dev']);

        $this->assertStringContainsString('porsiyon bulunamadı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertSame($before, $this->counts());
    }

    public function test_missing_pivot_is_not_created_on_activate(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $before = $this->counts();

        $r = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['kampus'], 'active' => true]);

        $this->assertStringContainsString('oluşturulmadı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertNull($this->pivotActive($p, $b));
        $this->assertSame($before, $this->counts());
    }

    public function test_missing_pivot_on_deactivate_is_reported_as_already_absent(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');

        $r = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => false]);

        $this->assertStringContainsString('zaten yok', $r['text']);
    }

    public function test_attach_if_missing_creates_pivot_only_with_active_portion_price(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $q = $this->product('Mocha');
        // Latte: kampüste aktif porsiyon fiyatı var ama pivot yok. Mocha: hiç fiyatı yok.
        $this->portion($p, $b, 'Standart', 100);

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, [
            'product_ids' => [$p->id, $q->id], 'stores' => ['kampus'], 'active' => true, 'attach_if_missing' => true,
        ]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertTrue($this->pivotActive($p, $b));
        $this->assertNull($this->pivotActive($q, $b));
        $this->assertStringContainsString('aktif porsiyon fiyatı yok', $r['text']);
    }

    public function test_attach_if_missing_rejected_with_all(): void
    {
        $this->store('gorukle');
        $p = $this->product('Latte');

        $r = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['all'], 'active' => true, 'attach_if_missing' => true]);

        $this->assertStringContainsString('ENGELLEYİCİ', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
    }

    public function test_row_limit_is_enforced(): void
    {
        config(['mcp_admin.max_rows_per_call' => 3]);
        $a = $this->store('gorukle');
        $cat = $this->category('Tatlılar');
        foreach (range(1, 5) as $i) {
            $this->sell($this->product("T{$i}", $cat), $a, 50);
        }
        $before = $this->counts();

        $r = $this->callTool($this->admin(), SetProductStatus::class, ['category_id' => $cat->id, 'stores' => ['gorukle'], 'active' => false]);

        $this->assertStringContainsString('en fazla 3 satır', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertSame(0, StoreProduct::where('is_active', false)->count());
        $this->assertSame($before, $this->counts());
    }

    public function test_activating_without_any_active_portion_warns_but_allows(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->attach($p, $a, false);
        $this->portion($p, $a, 'Standart', 100, active: false);

        $preview = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['gorukle'], 'active' => true]);

        $this->assertStringContainsString('🔴', $preview['text']);
        $this->assertStringContainsString('fiyatsız', $preview['text']);
        $this->assertStringContainsString('confirmation_token:', $preview['text']);
    }

    public function test_category_selection_includes_subcategories(): void
    {
        $a = $this->store('gorukle');
        $main = $this->category('Yiyecek');
        $group = $this->category('Tatlılar', $main);
        $sub = $this->category('Sütlü', $group);
        $p = $this->product('Sütlaç', $sub);
        $this->sell($p, $a, 50);

        $r = $this->previewAndApply($this->admin(), SetProductStatus::class, ['category_id' => $main->id, 'stores' => ['gorukle'], 'active' => false]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertFalse($this->pivotActive($p, $a));
    }

    public function test_requires_exactly_one_selector_and_valid_store(): void
    {
        $this->store('gorukle');
        $p = $this->product('Latte');

        $both = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'category_id' => 1, 'stores' => ['gorukle'], 'active' => false]);
        $this->assertStringContainsString('ENGELLEYİCİ', $both['text']);

        $badStore = $this->callTool($this->admin(), SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['yok'], 'active' => false]);
        $this->assertStringContainsString('Mağaza bulunamadı', $badStore['text']);
    }
}
