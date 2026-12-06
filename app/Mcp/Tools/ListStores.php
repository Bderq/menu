<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\PlanRenderer;
use App\Services\Mcp\CatalogQueryService;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListStores extends Tool
{
    protected string $name = 'list_stores';

    protected string $title = 'Mağazalar';

    protected string $description = 'Mağazaları (id, ad, slug) ve aktif ürün sayılarını listeler.';

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $lines = $svc->storeList()->map(fn ($s) => sprintf('- #%d %s (slug: %s) · %d aktif ürün', $s['id'], PlanRenderer::clean($s['name']), PlanRenderer::clean($s['slug']), $s['active_products']))->all();

        return Response::text($lines === [] ? 'Mağaza yok.' : implode("\n", $lines));
    }
}
