<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\PlanRenderer;
use App\Services\Mcp\CatalogQueryService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class SearchProducts extends Tool
{
    protected string $name = 'search_products';

    protected string $title = 'Ürün ara';

    protected string $description = 'Ürünleri ada, kategoriye, mağazaya ve duruma göre arar; mağaza başına aktif/pasif durumunu ve porsiyon/fiyat özetini döner. En çok 50 sonuç.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Ürün adında aranacak metin.'),
            'category_id' => $schema->integer()->description('Kategori id (alt kategoriler dahil).'),
            'store' => $schema->string()->description('Mağaza id veya slug.'),
            'status' => $schema->string()->enum(['active', 'inactive', 'all'])->description('Mağaza pivot durumu filtresi. Varsayılan: all.')->default('all'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Sonuç sayısı (≤50).')->default(20),
        ];
    }

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $d = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'store' => ['nullable'],
            'status' => ['nullable', 'in:active,inactive,all'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $r = $svc->searchProducts($d['query'] ?? null, $d['category_id'] ?? null, is_array($d['store'] ?? null) ? ($d['store'][0] ?? null) : ($d['store'] ?? null), $d['status'] ?? 'all', (int) ($d['limit'] ?? 20));

        if ($r['errors']) {
            return Response::error(implode("\n", $r['errors']));
        }

        $lines = ["Toplam eşleşen: {$r['total']} · gösterilen: {$r['rows']->count()}", ''];

        foreach ($r['rows'] as $p) {
            $lines[] = sprintf('- #%d **%s** (%s)%s', $p['id'], PlanRenderer::clean($p['name']), PlanRenderer::clean($p['category'] ?? '-'), $p['global_active'] ? '' : ' [global bayrak: pasif]');
            foreach ($p['stores'] as $s) {
                $portions = collect($s['portions'])->map(fn ($po) => PlanRenderer::clean($po['name']).' '.$po['price'].' TL'.($po['active'] ? '' : ' (pasif)'))->implode(', ');
                $lines[] = sprintf('  - %s (#%d): %s · %s', PlanRenderer::clean($s['store']), $s['store_id'], $s['active'] ? 'aktif' : 'PASİF', $portions ?: 'porsiyon yok');
            }
        }

        return Response::text(implode("\n", $lines));
    }
}
