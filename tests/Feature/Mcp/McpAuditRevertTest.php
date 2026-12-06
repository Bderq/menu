<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\ListRecentChanges;
use App\Mcp\Tools\RevertChange;
use App\Mcp\Tools\SetPrice;
use App\Mcp\Tools\SetProductStatus;
use App\Models\McpAuditLog;
use App\Models\StoreProduct;

class McpAuditRevertTest extends McpTestCase
{
    private function applied(): array
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $portion = $this->sell($p, $a, 100);
        $admin = $this->admin();

        $res = $this->previewAndApply($admin, SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110]);
        $this->assertFalse($res['error'], $res['text']);

        return [$admin, $p, $portion, $this->batchIdFrom($res['text'])];
    }

    public function test_apply_writes_one_audit_batch_with_row_changes(): void
    {
        [$admin, $p, $portion, $batch] = $this->applied();

        $log = McpAuditLog::where('batch_id', $batch)->firstOrFail();
        $this->assertSame('apply', $log->action);
        $this->assertSame('set_price', $log->tool);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertCount(1, $log->changes);
        $this->assertSame('store_product_portions', $log->changes[0]['model']);
        $this->assertSame($portion->id, $log->changes[0]['id']);
        $this->assertSame('price', $log->changes[0]['field']);
        $this->assertSame('100.00', $log->changes[0]['before']);
        $this->assertSame('110.00', $log->changes[0]['after']);
        $this->assertNull($log->reverted_at);
    }

    public function test_revert_restores_old_value_and_marks_batch(): void
    {
        [$admin, $p, $portion, $batch] = $this->applied();
        $before = $this->counts();

        $res = $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertFalse($res['error'], $res['text']);
        $this->assertSame('100.00', $this->priceOf($portion));
        $this->assertNotNull(McpAuditLog::where('batch_id', $batch)->first()->reverted_at);
        $this->assertSame(1, McpAuditLog::where('action', 'revert')->count());
        $this->assertSame($before, $this->counts());
    }

    public function test_revert_preview_writes_nothing(): void
    {
        [$admin, , $portion, $batch] = $this->applied();

        $r = $this->callTool($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertFalse($r['error']);
        $this->assertStringContainsString('110.00 TL → 100.00 TL', $r['text']);
        $this->assertSame('110.00', $this->priceOf($portion));
        $this->assertNull(McpAuditLog::where('batch_id', $batch)->first()->reverted_at);
    }

    public function test_double_revert_is_blocked(): void
    {
        [$admin, , $portion, $batch] = $this->applied();
        $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $again = $this->callTool($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertStringContainsString('zaten geri alınmış', $again['text']);
        $this->assertStringNotContainsString('confirmation_token:', $again['text']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_revert_skips_rows_changed_after_the_batch(): void
    {
        $a = $this->store('gorukle');
        $p = $this->product('Latte');
        $q = $this->product('Mocha');
        $pp = $this->sell($p, $a, 100);
        $qq = $this->sell($q, $a, 100);
        $admin = $this->admin();
        $res = $this->previewAndApply($admin, SetPrice::class, ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110]);
        // ikinci araç çağrısı yerine aynı batch'e iki satır koymak için pivot durumu ayrı batch; burada tek satırlık revert çakışma testi:
        $batch = $this->batchIdFrom($res['text']);

        $pp->fresh()->update(['price' => 120]); // sonradan elle değişti

        $r = $this->callTool($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertStringContainsString('sonradan değiştirilmiş', $r['text']);
        $this->assertStringContainsString('Geri alınabilecek satır kalmadı', $r['text']);
        $this->assertStringNotContainsString('confirmation_token:', $r['text']);
        $this->assertSame('120.00', $this->priceOf($pp));
        $this->assertSame('100.00', $this->priceOf($qq));
    }

    public function test_revert_partial_conflict_reverts_the_rest(): void
    {
        $a = $this->store('gorukle');
        $cat = $this->category('Tatlılar');
        $x = $this->sell($this->product('A', $cat), $a, 100);
        $y = $this->sell($this->product('B', $cat), $a, 100);
        $admin = $this->admin();
        $res = $this->previewAndApply($admin, \App\Mcp\Tools\BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 10]);
        $batch = $this->batchIdFrom($res['text']);

        $x->fresh()->update(['price' => 150]);

        $rev = $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertFalse($rev['error'], $rev['text']);
        $this->assertSame('150.00', $this->priceOf($x)); // atlandı
        $this->assertSame('100.00', $this->priceOf($y)); // geri alındı
        $this->assertStringContainsString('atlandı', $rev['text']);
    }

    public function test_revert_of_unknown_or_preview_or_revert_batch_is_refused(): void
    {
        [$admin, , , $batch] = $this->applied();
        $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $revertBatch = McpAuditLog::where('action', 'revert')->value('batch_id');
        $previewBatch = McpAuditLog::where('action', 'preview')->value('batch_id');

        foreach ([$revertBatch, $previewBatch, '00000000-0000-0000-0000-000000000000', 'not-a-uuid'] as $bad) {
            $r = $this->callTool($admin, RevertChange::class, ['batch_id' => $bad]);
            $this->assertStringContainsString('bulunamadı', $r['text'], (string) $bad);
        }
    }

    public function test_revert_of_attach_deactivates_instead_of_deleting(): void
    {
        $b = $this->store('kampus');
        $p = $this->product('Latte');
        $this->portion($p, $b, 'Standart', 100);
        $admin = $this->admin();

        $res = $this->previewAndApply($admin, SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['kampus'], 'active' => true, 'attach_if_missing' => true]);
        $this->assertFalse($res['error'], $res['text']);
        $this->assertSame(1, StoreProduct::count());
        $batch = $this->batchIdFrom($res['text']);

        $rev = $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $this->assertFalse($rev['error'], $rev['text']);
        $this->assertSame(1, StoreProduct::count()); // silinmedi
        $this->assertFalse((bool) StoreProduct::first()->is_active);
    }

    public function test_list_recent_changes_shows_batches_and_respects_limit(): void
    {
        [$admin, , , $batch] = $this->applied();
        $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $batch]);

        $r = $this->callTool($admin, ListRecentChanges::class, ['limit' => 1]);

        $this->assertSame(1, preg_match_all('/^- `/m', $r['text']));
        $this->assertStringContainsString('GERİ ALMA', $r['text']);

        $all = $this->callTool($admin, ListRecentChanges::class, ['limit' => 30]);
        $this->assertStringContainsString('GERİ ALINDI', $all['text']);
        $this->assertStringContainsString('Yönetici', $all['text']);
        $this->assertStringNotContainsString('admin@example.test', $all['text']);
    }
}
