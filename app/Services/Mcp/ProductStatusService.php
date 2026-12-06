<?php

namespace App\Services\Mcp;

use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use Illuminate\Support\Collection;

/**
 * Ürün aktif/pasif planı. Etkili durum = mağaza pivotu (store_products.is_active), çünkü public menü
 * (MenuService) yalnızca onu (ve porsiyon is_active'ini) filtreler; global products.is_active menüde
 * filtrelenmediği için BU SERVİS ONA DOKUNMAZ. Silme yoktur.
 */
class ProductStatusService
{
    public function __construct(
        private StoreResolver $stores,
        private ProductSelector $selector,
    ) {}

    /**
     * @param  array{product_ids?: ?array, category_id?: ?int, stores: array|string, active: bool, portion?: ?string, attach_if_missing?: bool}  $args
     */
    public function plan(array $args): ChangePlan
    {
        $plan = new ChangePlan;
        $active = (bool) $args['active'];
        $portionName = isset($args['portion']) && trim((string) $args['portion']) !== '' ? PriceService::normName($args['portion']) : null;
        $attach = (bool) ($args['attach_if_missing'] ?? false);

        $hasIds = ! empty($args['product_ids']);
        $hasCat = ! empty($args['category_id']);
        if ($hasIds === $hasCat) {
            $plan->errors[] = 'product_ids VEYA category_id verilmeli (ikisi birden ya da hiçbiri olmaz).';

            return $plan;
        }

        $resolved = $this->stores->resolve($args['stores']);
        array_push($plan->errors, ...$resolved['errors']);
        $storeScopeAll = $resolved['all'];

        if ($storeScopeAll && $attach) {
            $plan->errors[] = 'attach_if_missing "all" ile kullanılamaz: ürünü tüm mağazalara eklemek tehlikelidir, mağazaları tek tek belirtin.';
        }
        if ($attach && $portionName !== null) {
            $plan->errors[] = 'attach_if_missing yalnızca ürün pivotu için geçerlidir; portion ile birlikte kullanılamaz.';
        }
        if ($resolved['stores']->isEmpty() && $plan->errors === []) {
            $plan->errors[] = 'Hiç mağaza seçilmedi.';
        }

        $selected = $this->selector->select($args['product_ids'] ?? null, isset($args['category_id']) ? (int) $args['category_id'] : null);
        array_push($plan->errors, ...$selected['errors']);

        if ($plan->hasErrors()) {
            return $plan;
        }

        $products = $selected['products'];
        $stores = $resolved['stores']->keyBy('id');

        if ($products->isEmpty()) {
            $plan->errors[] = 'Seçilen kapsamda ürün yok.';

            return $plan;
        }

        $pivots = StoreProduct::whereIn('product_id', $products->pluck('id'))
            ->whereIn('store_id', $stores->keys())
            ->get()->keyBy(fn ($p) => $p->product_id.'-'.$p->store_id);

        $portions = StoreProductPortion::whereIn('product_id', $products->pluck('id'))
            ->whereIn('store_id', $stores->keys())
            ->orderBy('sort_order')->orderBy('id')
            ->get()->groupBy(fn ($p) => $p->product_id.'-'.$p->store_id);

        $nextSort = [];
        $verb = $active ? 'aktif' : 'pasif';

        foreach ($products as $product) {
            foreach ($stores as $store) {
                $k = $product->id.'-'.$store->id;
                $pivot = $pivots->get($k);
                $storePortions = $portions->get($k, collect());
                $label = ['product' => $product->name, 'store' => $store->name, 'product_id' => $product->id, 'store_id' => $store->id];
                $where = "{$product->name} / {$store->name}";

                // "all": yalnızca ürünün bağlı olduğu mağazalar (pivot ya da porsiyonu olanlar).
                if ($storeScopeAll && ! $pivot && $storePortions->isEmpty()) {
                    continue;
                }

                if ($portionName !== null) {
                    $this->planPortion($plan, $storePortions, $portionName, $active, $pivot, $label, $where, $verb);

                    continue;
                }

                if (! $pivot) {
                    if (! $active) {
                        $plan->skipped[] = "{$where}: bu mağazada zaten yok (pasifleştirilecek bir şey yok).";
                    } elseif (! $attach) {
                        $plan->skipped[] = "{$where}: üründe bu mağazaya bağlantı yok; oluşturulmadı (gerekirse attach_if_missing=true).";
                    } elseif (! $storePortions->contains(fn ($p) => $p->is_active)) {
                        $plan->skipped[] = "{$where}: bu mağazada aktif porsiyon fiyatı yok; attach_if_missing uygulanmadı.";
                    } else {
                        $nextSort[$store->id] ??= (int) StoreProduct::where('store_id', $store->id)->max('sort_order');
                        $plan->addChange($label + [
                            'model' => 'store_products', 'id' => null, 'field' => 'is_active',
                            'before' => null, 'after' => true, 'sort_order' => ++$nextSort[$store->id],
                            'portion' => '-', 'note' => 'yeni pivot satırı oluşturulur',
                        ]);
                    }

                    continue;
                }

                if ((bool) $pivot->is_active === $active) {
                    $plan->skipped[] = "{$where}: zaten {$verb}.";

                    continue;
                }

                $plan->addChange($label + [
                    'model' => 'store_products', 'id' => $pivot->id, 'field' => 'is_active',
                    'before' => (bool) $pivot->is_active, 'after' => $active, 'portion' => '-',
                ]);

                if ($active && ! $storePortions->contains(fn ($p) => $p->is_active)) {
                    $plan->warnings[] = "🔴 {$where}: aktifleştirilen ürünün bu mağazada hiç AKTİF porsiyonu/fiyatı yok; menüde fiyatsız/boş görünür.";
                }
            }
        }

        $max = (int) config('mcp_admin.max_rows_per_call', 200);
        if (count($plan->changes) > $max) {
            $plan->errors[] = 'Tek çağrıda en fazla '.$max.' satır değişebilir; '.count($plan->changes).' satır bulundu. Kapsamı daraltın (mağaza/kategori/ürün listesi).';
        }

        return $plan;
    }

    private function planPortion(ChangePlan $plan, Collection $storePortions, string $portionName, bool $active, ?StoreProduct $pivot, array $label, string $where, string $verb): void
    {
        $matches = $storePortions->filter(fn ($p) => PriceService::normName($p->name) === $portionName)->values();

        if ($matches->isEmpty()) {
            $plan->skipped[] = "{$where}: porsiyon bulunamadı.";

            return;
        }

        if ($matches->count() > 1) {
            $plan->errors[] = "{$where}: birden çok porsiyon eşleşti; belirsiz.";

            return;
        }

        $portion = $matches->first();

        if ((bool) $portion->is_active === $active) {
            $plan->skipped[] = "{$where} / {$portion->name}: porsiyon zaten {$verb}.";

            return;
        }

        $plan->addChange($label + [
            'model' => 'store_product_portions', 'id' => $portion->id, 'field' => 'is_active',
            'before' => (bool) $portion->is_active, 'after' => $active, 'portion' => $portion->name,
        ]);

        if ($active && $pivot && ! $pivot->is_active) {
            $plan->warnings[] = "⚠ {$where} / {$portion->name}: ürün bu mağazada pasif; porsiyon aktif olsa da menüde görünmez.";
        }
        if (! $active && $storePortions->where('is_active', true)->where('id', '!=', $portion->id)->isEmpty()) {
            $plan->warnings[] = "🔴 {$where} / {$portion->name}: bu, ürünün son aktif porsiyonu; menüde fiyatsız/boş görünür.";
        }
    }
}
