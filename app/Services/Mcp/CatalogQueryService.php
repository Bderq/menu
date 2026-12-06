<?php

namespace App\Services\Mcp;

use App\Models\Campaign;
use App\Models\Category;
use App\Models\McpAuditLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use Illuminate\Support\Collection;

/** Salt-okuma sorguları (MCP okuma araçları). Üye/kişisel veri döndürmez. */
class CatalogQueryService
{
    public function __construct(private StoreResolver $stores, private ProductSelector $selector) {}

    /** @return array{rows: Collection, total: int, errors: list<string>} */
    public function searchProducts(?string $query, ?int $categoryId, array|string|int|null $store, string $status, int $limit): array
    {
        $limit = max(1, min(50, $limit));
        $errors = [];
        $storeIds = null;

        if ($store !== null && $store !== '' && $store !== []) {
            $r = $this->stores->resolve([$store]);
            $errors = $r['errors'];
            $storeIds = $r['stores']->pluck('id')->all();
            if ($errors) {
                return ['rows' => collect(), 'total' => 0, 'errors' => $errors];
            }
        }

        $q = Product::query()->with('category');

        if ($query !== null && trim($query) !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($query)).'%';
            $q->where('name', 'ilike', $term);
        }
        if ($categoryId) {
            $q->whereIn('category_id', $this->selector->categoryTreeIds($categoryId));
        }
        if ($storeIds !== null) {
            $q->whereHas('storeProducts', fn ($s) => $s->whereIn('store_id', $storeIds));
        }
        if ($status !== 'all') {
            $want = $status === 'active';
            $q->whereHas('storeProducts', function ($s) use ($want, $storeIds) {
                $s->where('is_active', $want);
                if ($storeIds !== null) {
                    $s->whereIn('store_id', $storeIds);
                }
            });
        }

        $total = (clone $q)->count();
        $products = $q->orderBy('name')->limit($limit)->get();

        return ['rows' => $this->summarize($products, $storeIds), 'total' => $total, 'errors' => []];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function summarize(Collection $products, ?array $storeIds = null): Collection
    {
        $ids = $products->pluck('id');
        $pivots = StoreProduct::whereIn('product_id', $ids)->when($storeIds, fn ($q) => $q->whereIn('store_id', $storeIds))->get()->groupBy('product_id');
        $portions = StoreProductPortion::whereIn('product_id', $ids)->when($storeIds, fn ($q) => $q->whereIn('store_id', $storeIds))
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $stores = Store::pluck('name', 'id');

        return $products->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category?->name,
            'global_active' => (bool) $p->is_active,
            'stores' => ($pivots->get($p->id) ?? collect())->map(fn ($pv) => [
                'store_id' => $pv->store_id,
                'store' => $stores[$pv->store_id] ?? '?',
                'active' => (bool) $pv->is_active,
                'portions' => ($portions->get($p->id) ?? collect())->where('store_id', $pv->store_id)->map(fn ($po) => [
                    'id' => $po->id, 'name' => $po->name, 'price' => number_format((float) $po->price, 2, '.', ''), 'active' => (bool) $po->is_active,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** @return array<string, mixed>|null */
    public function product(int $id): ?array
    {
        $p = Product::with(['category', 'allergens', 'dietTypes'])->find($id);
        if (! $p) {
            return null;
        }

        $row = $this->summarize(collect([$p]))->first();
        $row['description'] = $p->description;
        $row['allergens'] = $p->allergens->pluck('name')->all();
        $row['diet_types'] = $p->dietTypes->pluck('name')->all();

        $now = now();
        $row['campaigns'] = Campaign::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now))
            ->whereHas('items', fn ($q) => $q->where('product_id', $id))
            ->get()->map(fn ($c) => ['id' => $c->id, 'title' => $c->display_title, 'type' => $c->type->value ?? (string) $c->type])->all();

        return $row;
    }

    /** @return list<array<string, mixed>> */
    public function categoryTree(): array
    {
        $counts = Product::selectRaw('category_id, count(*) c')->groupBy('category_id')->pluck('c', 'category_id');
        $all = Category::orderBy('sort_order')->get()->groupBy('parent_id');

        $build = function (?int $parent) use (&$build, $all, $counts) {
            return ($all->get($parent) ?? collect())->map(function ($c) use (&$build, $counts) {
                $children = $build($c->id);
                $own = (int) ($counts[$c->id] ?? 0);

                return [
                    'id' => $c->id, 'name' => $c->name, 'type' => $c->type->value ?? (string) $c->type,
                    'product_count' => $own + array_sum(array_column($children, 'product_count')),
                    'children' => $children,
                ];
            })->values()->all();
        };

        return $build(null);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function storeList(): Collection
    {
        $active = StoreProduct::where('is_active', true)->selectRaw('store_id, count(*) c')->groupBy('store_id')->pluck('c', 'store_id');

        return Store::orderBy('id')->get()->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'active_products' => (int) ($active[$s->id] ?? 0),
        ]);
    }

    /** @return array{rows: list<array<string, mixed>>, errors: list<string>, global_inactive: Collection} */
    public function inactiveProducts(array|string|int|null $store, int $limit = 200): array
    {
        $storeIds = null;
        if ($store !== null && $store !== '' && $store !== []) {
            $r = $this->stores->resolve([$store]);
            if ($r['errors']) {
                return ['rows' => [], 'errors' => $r['errors'], 'global_inactive' => collect()];
            }
            $storeIds = $r['stores']->pluck('id')->all();
        }

        $pivots = StoreProduct::where('is_active', false)
            ->when($storeIds, fn ($q) => $q->whereIn('store_id', $storeIds))
            ->with(['product:id,name', 'store:id,name'])
            ->orderBy('store_id')->limit($limit)->get();

        $rows = $pivots->map(fn ($p) => [
            'store' => $p->store?->name, 'store_id' => $p->store_id, 'product_id' => $p->product_id, 'product' => $p->product?->name,
        ])->all();

        return [
            'rows' => $rows,
            'errors' => [],
            'global_inactive' => Product::where('is_active', false)->orderBy('name')->limit($limit)->get(['id', 'name']),
        ];
    }

    /** @return Collection<int, McpAuditLog> */
    public function recentChanges(int $limit): Collection
    {
        return McpAuditLog::with('user:id,name')
            ->whereIn('action', ['apply', 'revert'])
            ->orderByDesc('id')->limit(max(1, min(30, $limit)))->get();
    }
}
