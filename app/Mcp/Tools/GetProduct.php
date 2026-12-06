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
class GetProduct extends Tool
{
    protected string $name = 'get_product';

    protected string $title = 'Ürün detayı';

    protected string $description = 'Bir ürünün tüm mağazalardaki pivot durumunu, porsiyonlarını ve fiyatlarını, alerjen/diyet bilgisini ve aktif kampanyası olup olmadığını döner.';

    public function schema(JsonSchema $schema): array
    {
        return ['product_id' => $schema->integer()->description('Ürün id.')->required()];
    }

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $d = $request->validate(['product_id' => ['required', 'integer', 'min:1']]);
        $p = $svc->product((int) $d['product_id']);

        if (! $p) {
            return Response::error('Ürün bulunamadı.');
        }

        $lines = [
            sprintf('# #%d %s', $p['id'], PlanRenderer::clean($p['name'])),
            'Kategori: '.PlanRenderer::clean($p['category'] ?? '-').' · global bayrak: '.($p['global_active'] ? 'aktif' : 'pasif').' (menü bunu filtrelemez)',
            'Alerjenler: '.(PlanRenderer::clean(implode(', ', $p['allergens'])) ?: '-').' · Diyet: '.(PlanRenderer::clean(implode(', ', $p['diet_types'])) ?: '-'),
            '',
        ];

        foreach ($p['stores'] as $s) {
            $lines[] = sprintf('- %s (#%d): %s', PlanRenderer::clean($s['store']), $s['store_id'], $s['active'] ? 'aktif' : 'PASİF');
            foreach ($s['portions'] as $po) {
                $lines[] = sprintf('  - porsiyon #%d %s: %s TL%s', $po['id'], PlanRenderer::clean($po['name']), $po['price'], $po['active'] ? '' : ' (pasif)');
            }
        }

        $lines[] = '';
        $lines[] = $p['campaigns'] === []
            ? 'Aktif kampanya: yok'
            : 'Aktif kampanya: '.collect($p['campaigns'])->map(fn ($c) => PlanRenderer::clean($c['title']))->implode(', ');

        return Response::text(implode("\n", $lines));
    }
}
