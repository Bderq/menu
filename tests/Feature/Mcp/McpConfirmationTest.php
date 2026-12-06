<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\SetPrice;
use App\Models\McpAuditLog;

class McpConfirmationTest extends McpTestCase
{
    private function setup1(): array
    {
        $store = $this->store('gorukle', 'Görükle');
        $p = $this->product('Latte');
        $portion = $this->sell($p, $store, 100);

        return [$store, $p, $portion];
    }

    private function args($p): array
    {
        return ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 110];
    }

    public function test_preview_writes_nothing_but_is_logged_as_preview(): void
    {
        [, $p, $portion] = $this->setup1();
        $before = $this->counts();

        $r = $this->callTool($this->admin(), SetPrice::class, $this->args($p));

        $this->assertFalse($r['error']);
        $this->assertStringContainsString('ÖNİZLEME', $r['text']);
        $this->assertStringContainsString('100.00 TL → 110.00 TL', $r['text']);
        $this->assertSame('100.00', $this->priceOf($portion));
        $this->assertSame($before, $this->counts());
        $this->assertSame(1, McpAuditLog::where('action', 'preview')->count());
        $this->assertSame([], McpAuditLog::first()->changes);
        $this->assertSame(0, McpAuditLog::where('action', 'apply')->count());
    }

    public function test_token_applies_and_is_single_use(): void
    {
        [, $p, $portion] = $this->setup1();
        $admin = $this->admin();

        $preview = $this->callTool($admin, SetPrice::class, $this->args($p));
        $token = $this->tokenFrom($preview['text']);

        $ok = $this->callTool($admin, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);
        $this->assertFalse($ok['error'], $ok['text']);
        $this->assertStringContainsString('UYGULANDI', $ok['text']);
        $this->assertSame('110.00', $this->priceOf($portion));

        // aynı token tekrar: reddedilir, fiyat tekrar değişmez
        $portion->fresh()->update(['price' => 100]);
        $again = $this->callTool($admin, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);
        $this->assertTrue($again['error']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_token_expires(): void
    {
        [, $p, $portion] = $this->setup1();
        $admin = $this->admin();
        $token = $this->tokenFrom($this->callTool($admin, SetPrice::class, $this->args($p))['text']);

        $this->travel(11)->minutes();

        $r = $this->callTool($admin, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);
        $this->assertTrue($r['error']);
        $this->assertStringContainsString('süresi dolmuş', $r['text']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_changed_arguments_are_rejected(): void
    {
        [, $p, $portion] = $this->setup1();
        $admin = $this->admin();
        $token = $this->tokenFrom($this->callTool($admin, SetPrice::class, $this->args($p))['text']);

        $tampered = ['product_id' => $p->id, 'store' => 'gorukle', 'price' => 119, 'confirmation_token' => $token];
        $r = $this->callTool($admin, SetPrice::class, $tampered);

        $this->assertTrue($r['error']);
        $this->assertStringContainsString('Argümanlar', $r['text']);
        $this->assertSame('100.00', $this->priceOf($portion));

        // doğru argümanlarla hâlâ kullanılabilir (uyuşmazlık token'ı tüketmedi)
        $ok = $this->callTool($admin, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);
        $this->assertFalse($ok['error'], $ok['text']);
    }

    public function test_token_is_bound_to_the_user(): void
    {
        [, $p, $portion] = $this->setup1();
        $admin = $this->admin('a@example.test');
        $token = $this->tokenFrom($this->callTool($admin, SetPrice::class, $this->args($p))['text']);

        $other = \App\Models\User::factory()->create(['email' => 'b@example.test']);
        $r = $this->callTool($other, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);

        $this->assertTrue($r['error']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_data_changed_between_preview_and_apply_is_rejected(): void
    {
        [, $p, $portion] = $this->setup1();
        $admin = $this->admin();
        $token = $this->tokenFrom($this->callTool($admin, SetPrice::class, $this->args($p))['text']);

        $portion->update(['price' => 105]); // arada Filament'ten biri değiştirdi

        $r = $this->callTool($admin, SetPrice::class, $this->args($p) + ['confirmation_token' => $token]);

        $this->assertTrue($r['error']);
        $this->assertStringContainsString('Veri değişti', $r['text']);
        $this->assertSame('105.00', $this->priceOf($portion));
        $this->assertSame(0, McpAuditLog::where('action', 'apply')->count());
    }

    public function test_garbage_token_is_rejected(): void
    {
        [, $p, $portion] = $this->setup1();

        $r = $this->callTool($this->admin(), SetPrice::class, $this->args($p) + ['confirmation_token' => str_repeat('a', 40)]);

        $this->assertTrue($r['error']);
        $this->assertSame('100.00', $this->priceOf($portion));
    }

    public function test_token_is_not_stored_in_audit_arguments(): void
    {
        [, $p] = $this->setup1();
        $admin = $this->admin();
        $this->previewAndApply($admin, SetPrice::class, $this->args($p));

        foreach (McpAuditLog::all() as $log) {
            $this->assertArrayNotHasKey('confirmation_token', $log->arguments);
        }
    }
}
