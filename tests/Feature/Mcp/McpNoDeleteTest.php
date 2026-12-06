<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\BulkAdjustPrice;
use App\Mcp\Tools\RevertChange;
use App\Mcp\Tools\SetPrice;
use App\Mcp\Tools\SetProductStatus;
use Illuminate\Support\Facades\DB;

class McpNoDeleteTest extends McpTestCase
{
    public function test_no_delete_statement_is_ever_issued_by_write_tools(): void
    {
        $a = $this->store('gorukle');
        $cat = $this->category('Tatlılar');
        $p = $this->product('Sütlaç', $cat);
        $this->sell($p, $a, 100);
        $this->portion($p, $a, 'Büyük', 150);
        $admin = $this->admin();
        $before = $this->counts();

        $deletes = [];
        DB::listen(function ($q) use (&$deletes) {
            if (preg_match('/^\s*(delete\s+from|truncate)\b/i', $q->sql)) {
                $deletes[] = $q->sql;
            }
        });

        $r1 = $this->previewAndApply($admin, SetPrice::class, ['product_id' => $p->id, 'store' => 'all', 'price' => 120]);
        $r2 = $this->previewAndApply($admin, BulkAdjustPrice::class, ['category_id' => $cat->id, 'mode' => 'percent', 'value' => 5]);
        $r3 = $this->previewAndApply($admin, SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['all'], 'active' => false]);
        $r4 = $this->previewAndApply($admin, SetProductStatus::class, ['product_ids' => [$p->id], 'stores' => ['all'], 'active' => false, 'portion' => 'Büyük']);
        $r5 = $this->previewAndApply($admin, RevertChange::class, ['batch_id' => $this->batchIdFrom($r3['text'])]);

        foreach ([$r1, $r2, $r3, $r4, $r5] as $r) {
            $this->assertFalse($r['error'], $r['text']);
        }

        $this->assertSame([], $deletes);
        $this->assertSame($before, $this->counts());
    }

    public function test_tools_do_not_include_any_delete_like_tool(): void
    {
        $names = collect((new \ReflectionClass(\App\Mcp\Servers\AdminServer::class))->getProperty('tools')->getDefaultValue())
            ->map(fn ($c) => (new $c)->name());

        $this->assertEmpty($names->filter(fn ($n) => preg_match('/delete|remove|destroy|drop|sql/i', $n)));
    }
}
