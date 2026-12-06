<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\PlanRenderer;
use App\Services\Mcp\CatalogQueryService;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListCategories extends Tool
{
    protected string $name = 'list_categories';

    protected string $title = 'Kategori ağacı';

    protected string $description = 'Kategori ağacını (ana kategori → grup → alt grup) ve ürün sayılarını döner. category_id değerleri için kullanın.';

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $lines = [];
        $walk = function (array $nodes, int $depth) use (&$walk, &$lines) {
            foreach ($nodes as $n) {
                $lines[] = str_repeat('  ', $depth).sprintf('- #%d %s [%s] · %d ürün', $n['id'], PlanRenderer::clean($n['name']), $n['type'], $n['product_count']);
                $walk($n['children'], $depth + 1);
            }
        };
        $walk($svc->categoryTree(), 0);

        return Response::text($lines === [] ? 'Kategori yok.' : implode("\n", $lines));
    }
}
