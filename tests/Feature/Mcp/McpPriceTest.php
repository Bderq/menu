<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\BulkAdjustPrice;
use App\Mcp\Tools\SetPrice;
use App\Models\Campaign;
use App\Models\CampaignItem;

class McpPriceTest extends McpTestCase
{
    public function test_set_price_single_store_and_other_store_untouched(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $pa = $this->sell($p, $a, 100);
        $pb = $this->sell($p, $b, 100);
        $before = $this->counts();

        $r = $this->previewAndApply($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110.5]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertSame('110.50', $this->priceOf($pa));
        $this->assertSame('100.00', $this->priceOf($pb));
        $this->assertSame($before, $this->counts());
    }

    public function test_set_price_all_stores_by_id_or_all(): void
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $pa = $this->sell($p, $a, 100);
        $pb = $this->sell($p, $b, 100);

        $r = $this->previewAndApply($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'all', 'price' => 105]);

        $this->assertFalse($r['error'], $r['text']);
        $this->assertSame('105.00', $this->priceOf($pa));
        $this->assertSame('105.00', $this->priceOf($pb));

        $c = $this->sell($this->product('Mocha'), $a, 80);
        $by = $this->previewAndApply($this->admin(), SetPrice::class, ['product_id' => $c->product_id, 'store' => (string) $a->id, 'price' => 90]);
        $this->assertFalse($by['error'], $by['text']);
        $this->assertSame('90.00', $this->priceOf($c));
    }

    public function test_portion_name_is_case_and_space_insensitive_and_defaults_to_standart(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $std = $this->sell($p, $a, 100);
        $big = $this->portion($p, $a, 'Büyük', 130);

        $this->previewAndApply($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 101]);
        $this->assertSame('101.00', $this->priceOf($std));
        $this->assertSame('130.00', $this->priceOf($big));

        $this->previewAndApply($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'portion' => '  büyük ', 'price' => 135]);
        $this->assertSame('135.00', $this->priceOf($big));
    }

    public function test_missing_portion_is_an_error_and_nothing_is_created(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $before = $this->counts();

        $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'portion' => 'Dev', 'price' => 120]);

        $this->assertStringContainsString('Porsiyon bulunamadı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertSame($before, $this->counts());
    }

    public function test_product_without_portions_in_store_is_reported(): void
    {
        $this->store('gorukle');
        $p = $this->product('Latte');

        $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 120]);

        $this->assertStringContainsString('Porsiyon bulunamadı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
    }

    public function test_ambiguous_portion_is_an_error(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);
        $this->portion($p, $a, 'standart', 90);

        $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 120]);

        $this->assertStringContainsString('belirsiz', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
    }

    public function test_invalid_prices_are_rejected(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $portion = $this->sell($p, $a, 100);

        foreach ([0, -5, 100001, 12.345] as $bad) {
            $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => $bad]);
            $this->assertStringContainsString('Geçersiz fiyat', $r['text'], "price={$bad}");
            $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        }

        $nan = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 'abc']);
        $this->assertTrue($nan['error']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_large_change_needs_explicit_flag(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $portion = $this->sell($p, $a, 100);
        $args = ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 160];

        $blocked = $this->callTool($this->admin(), SetPrice::class, $args);
        $this->assertStringContainsString('allow_large_change=true', $blocked['text']);
        $this->assertStringNotContainsString('confirmation_token:', $blocked['text']);

        $ok = $this->previewAndApply($this->admin(), SetPrice::class, $args + ['allow_large_change' => true]);
        $this->assertFalse($ok['error'], $ok['text']);
        $this->assertSame('160.00', $this->priceOf($portion));
    }

    public function test_inactive_portion_is_skipped(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->attach($p, $a);
        $off = $this->portion($p, $a, 'Standart', 100, active: false);

        $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110]);

        $this->assertStringContainsString('pasif porsiyon atlandı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertSame('100.00', $this->priceOf($off));
    }

    public function test_campaign_warning_in_preview(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $this->sell($p, $a, 100);

        $campaign = Campaign::create([
            'name' => 'Happy', 'display_title' => 'Mutlu Saat', 'type' => 'percentage', 'value' => 10, 'priority' => 1, 'is_active' => true,
        ]);
        CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $p->id, 'sort' => 0]);
        $campaign->stores()->attach($a->id, ['is_active' => true]);

        $r = $this->callTool($this->admin(), SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110]);

        $this->assertStringContainsString('Mutlu Saat', $r['text']);
        $this->assertStringContainsString('GÜNCELLENMEZ', $r['text']);
        $this->assertStringContainsString('confirmation_token:', $r['text']); // uyarı engellemez
    }

    // ---- bulk ----

    private function dessertMenu(): array
    {
        $a = $this->store('gorukle');
        $b = $this->store('kampus');
        $cat = $this->category('Tatlılar');
        $t1 = $this->product('Sütlaç', $cat);
        $t2 = $this->product('Baklava', $cat);
        $other = $this->product('Latte', $this->category('Kahve'));

        return [$a, $b, $cat, [
            's1' => $this->sell($t1, $a, 100), 's1b' => $this->sell($t1, $b, 100),
            's2' => $this->sell($t2, $a, 33.33),
            'x' => $this->sell($other, $a, 100),
        ]];
    }

    public function test_bulk_percent_applies_to_category_in_all_stores(): void
    {
        [, , $cat, $r] = $this->dessertMenu();
        $before = $this->counts();

        $res = $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 8]);

        $this->assertFalse($res['error'], $res['text']);
        $this->assertSame('108.00', $this->priceOf($r['s1']));
        $this->assertSame('108.00', $this->priceOf($r['s1b']));
        $this->assertSame('36.00', $this->priceOf($r['s2'])); // 33.33 * 1.08 = 35.9964 -> 36.00
        $this->assertSame('100.00', $this->priceOf($r['x'])); // başka kategori
        $this->assertSame($before, $this->counts());
    }

    public function test_bulk_preview_states_all_stores_scope_explicitly(): void
    {
        [, , $cat] = $this->dessertMenu();

        $res = $this->callTool($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 8]);

        $this->assertStringContainsString('TÜM mağazalar', $res['text']);
    }

    public function test_bulk_store_filter_amount_and_discount(): void
    {
        [, , $cat, $r] = $this->dessertMenu();

        $res = $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'store' => 'kampus', 'mode' => 'amount', 'value' => -10]);

        $this->assertFalse($res['error'], $res['text']);
        $this->assertSame('90.00', $this->priceOf($r['s1b']));
        $this->assertSame('100.00', $this->priceOf($r['s1']));
    }

    public function test_bulk_set_requires_portion_and_sets_price(): void
    {
        [, , $cat, $r] = $this->dessertMenu();

        $noPortion = $this->callTool($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'set', 'value' => 50]);
        $this->assertStringContainsString('portion belirtilmeli', $noPortion['text']);

        $res = $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'set', 'value' => 50, 'portion' => 'Standart', 'allow_large_change' => true]);
        $this->assertFalse($res['error'], $res['text']);
        $this->assertSame('50.00', $this->priceOf($r['s1']));
        $this->assertSame('50.00', $this->priceOf($r['s2']));
    }

    public function test_bulk_rounding_steps(): void
    {
        $a = $this->store('gorukle');
        $cat = $this->category('Tatlılar');
        $x = $this->sell($this->product('A', $cat), $a, 47);
        $y = $this->sell($this->product('B', $cat), $a, 123);

        // 47 * 1.08 = 50.76 -> 5'in katı: 50 ; 123 * 1.08 = 132.84 -> 135
        $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 8, 'rounding' => 5]);
        $this->assertSame('50.00', $this->priceOf($x));
        $this->assertSame('135.00', $this->priceOf($y));

        // 0.5 adımı: 50 * 1.03 = 51.5 ; 135 * 1.03 = 139.05 -> 139.00
        $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 3, 'rounding' => 0.5]);
        $this->assertSame('51.50', $this->priceOf($x));
        $this->assertSame('139.00', $this->priceOf($y));
    }

    public function test_bulk_skips_inactive_portions(): void
    {
        $a = $this->store('gorukle');
        $cat = $this->category('Tatlılar');
        $p = $this->product('A', $cat);
        $std = $this->sell($p, $a, 100);
        $off = $this->portion($p, $a, 'Eski', 80, active: false);

        $res = $this->previewAndApply($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 10]);

        $this->assertFalse($res['error'], $res['text']);
        $this->assertStringContainsString('1 pasif porsiyon atlandı', $res['text']);
        $this->assertSame('110.00', $this->priceOf($std));
        $this->assertSame('80.00', $this->priceOf($off));
    }

    public function test_bulk_requires_a_filter_and_valid_mode(): void
    {
        $this->dessertMenu();

        $noFilter = $this->callTool($this->admin(), BulkAdjustPrice::class, ['mode' => 'percent', 'value' => 8]);
        $this->assertStringContainsString('En az bir filtre', $noFilter['text']);
        $this->assertStringNotContainsString('confirmation_token:', $noFilter['text']);

        $badMode = $this->callTool($this->admin(), BulkAdjustPrice::class, ['category_id' => 1, 'mode' => 'multiply', 'value' => 8]);
        $this->assertTrue($badMode['error']);
    }

    public function test_bulk_large_change_blocked_without_flag(): void
    {
        [, , $cat, $r] = $this->dessertMenu();

        $res = $this->callTool($this->admin(), BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 80]);

        $this->assertStringContainsString('allow_large_change=true', $res['text']);
        $this->assertStringNotContainsString('confirmation_token:', $res['text']);
        $this->assertSame('100.00', $this->priceOf($r['s1']));
    }

    public function test_bulk_is_atomic_when_a_row_changes_midway(): void
    {
        [, , $cat, $r] = $this->dessertMenu();
        $admin = $this->admin();
        $args = ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 10];
        $token = $this->tokenFrom($this->callTool($admin, BulkAdjustPrice::class, $args)['text']);

        // Bir satır (sıralamada sonradan gelen) önizlemeden sonra değişti -> hiçbir satır yazılmamalı.
        $r['s2']->fresh()->update(['price' => 40]);

        $res = $this->callTool($admin, BulkAdjustPrice::class, $args + ['confirmation_token' => $token]);

        $this->assertTrue($res['error']);
        $this->assertSame('100.00', $this->priceOf($r['s1']));
        $this->assertSame('100.00', $this->priceOf($r['s1b']));
        $this->assertSame('40.00', $this->priceOf($r['s2']));
    }

    public function test_writer_rolls_back_everything_on_mid_batch_conflict(): void
    {
        // ChangeWriter doğrudan: 2. satırın before'u bayat -> 1. satır da geri alınır, log yazılmaz.
        $a = $this->store('gorukle');
        $p1 = $this->sell($this->product('A'), $a, 100);
        $p2 = $this->sell($this->product('B'), $a, 100);
        $admin = $this->admin();

        $changes = [
            ['model' => 'store_product_portions', 'id' => $p1->id, 'field' => 'price', 'before' => '100.00', 'after' => '110.00'],
            ['model' => 'store_product_portions', 'id' => $p2->id, 'field' => 'price', 'before' => '99.00', 'after' => '110.00'], // bayat
        ];

        try {
            app(\App\Services\Mcp\ChangeWriter::class)->commit($admin, 'test', 'apply', [], $changes);
            $this->fail('Conflict bekleniyordu.');
        } catch (\App\Services\Mcp\ChangeConflictException) {
        }

        $this->assertSame('100.00', $this->priceOf($p1));
        $this->assertSame(0, \App\Models\McpAuditLog::count());
    }

    public function test_writer_refuses_non_whitelisted_fields(): void
    {
        $a = $this->store('gorukle');
        $p = $this->sell($this->product('A'), $a, 100);

        $this->expectException(\App\Services\Mcp\ChangeConflictException::class);

        app(\App\Services\Mcp\ChangeWriter::class)->commit($this->admin(), 'test', 'apply', [], [
            ['model' => 'store_product_portions', 'id' => $p->id, 'field' => 'name', 'before' => 'Standart', 'after' => 'X'],
        ]);
    }
}
