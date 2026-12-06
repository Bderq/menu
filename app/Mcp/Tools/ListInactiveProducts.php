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
class ListInactiveProducts extends Tool
{
    protected string $name = 'list_inactive_products';

    protected string $title = 'Pasif ürünler';

    protected string $description = 'Mağaza bazında pasif (menüde görünmeyen) ürünleri listeler; ayrıca global bayrağı pasif olan ürünleri bilgi olarak ekler (menü global bayrağı filtrelemez).';

    public function schema(JsonSchema $schema): array
    {
        return ['store' => $schema->string()->description('Mağaza id veya slug (verilmezse tümü).')];
    }

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $d = $request->validate(['store' => ['nullable']]);
        $r = $svc->inactiveProducts(is_array($d['store'] ?? null) ? ($d['store'][0] ?? null) : ($d['store'] ?? null));

        if ($r['errors']) {
            return Response::error(implode("\n", $r['errors']));
        }

        $lines = ['Mağaza bazında pasif ürünler ('.count($r['rows']).'):'];
        foreach ($r['rows'] as $row) {
            $lines[] = sprintf('- %s (#%d): #%d %s', PlanRenderer::clean($row['store']), $row['store_id'], $row['product_id'], PlanRenderer::clean($row['product']));
        }
        if ($r['rows'] === []) {
            $lines[] = '- yok';
        }

        if ($r['global_inactive']->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Global bayrağı pasif ürünler (bilgi; menü bu bayrağı filtrelemez):';
            foreach ($r['global_inactive'] as $p) {
                $lines[] = sprintf('- #%d %s', $p->id, PlanRenderer::clean($p->name));
            }
        }

        return Response::text(implode("\n", $lines));
    }
}
