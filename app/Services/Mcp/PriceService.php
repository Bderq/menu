<?php

namespace App\Services\Mcp;

use App\Models\Campaign;
use App\Models\Product;
use App\Models\StoreProductPortion;
use Illuminate\Support\Collection;

/**
 * Fiyat planı. Fiyat YALNIZCA store_product_portions.price üzerinde değişir; porsiyon satırı yoksa
 * oluşturulmaz, silme yoktur. Yalnızca aktif porsiyonlar etkilenir.
 */
class PriceService
{
    public const MAX_PRICE = 100000;

    public function __construct(
        private StoreResolver $stores,
        private ProductSelector $selector,
    ) {}

    public static function normName(mixed $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    public static function validPrice(mixed $price): bool
    {
        if (! is_numeric($price)) {
            return false;
        }

        // en çok 2 ondalık
        if (! preg_match('/^\d+(\.\d{1,2})?$/', rtrim(rtrim(number_format((float) $price, 6, '.', ''), '0'), '.'))) {
            return false;
        }

        return (float) $price > 0 && (float) $price <= self::MAX_PRICE;
    }

    /**
     * @param  array{product_id: int, store: int|string, portion?: ?string, price: int|float|string, allow_large_change?: bool}  $args
     */
    public function planSet(array $args): ChangePlan
    {
        $plan = new ChangePlan;

        if (! self::validPrice($args['price'] ?? null)) {
            $plan->errors[] = 'Geçersiz fiyat: 0\'dan büyük, en çok '.self::MAX_PRICE.' ve en çok 2 ondalıklı olmalı.';

            return $plan;
        }

        $price = round((float) $args['price'], 2);
        $portion = trim((string) ($args['portion'] ?? '')) !== '' ? (string) $args['portion'] : 'Standart';

        $resolved = $this->stores->resolve([$args['store']]);
        array_push($plan->errors, ...$resolved['errors']);

        $selected = $this->selector->select([(int) $args['product_id']], null);
        array_push($plan->errors, ...$selected['errors']);

        if ($plan->hasErrors()) {
            return $plan;
        }

        $plan->notes[] = 'Porsiyon: '.$portion.' · Mağaza kapsamı: '.($resolved['all'] ? 'TÜM mağazalar' : $resolved['stores']->pluck('name')->implode(', '));

        $this->build($plan, $selected['products'], $resolved['stores'], $portion, fn () => $price, (bool) ($args['allow_large_change'] ?? false), $resolved['all']);

        if ($plan->isEmpty() && ! $plan->hasErrors() && ($plan->skipped === [] || $this->portionNotFoundEverywhere($plan))) {
            $plan->errors[] = "Porsiyon bulunamadı: \"{$portion}\" (hiçbir hedef mağazada eşleşme yok).";
        }

        return $plan;
    }

    /**
     * @param  array{category_id?: ?int, product_ids?: ?array, store?: array|string|int|null, mode: string, value: int|float|string, rounding?: int|float|string|null, portion?: ?string, allow_large_change?: bool}  $args
     */
    public function planBulk(array $args): ChangePlan
    {
        $plan = new ChangePlan;
        $mode = (string) ($args['mode'] ?? '');
        $value = $args['value'] ?? null;
        $rounding = isset($args['rounding']) && $args['rounding'] !== '' ? (float) $args['rounding'] : null;
        $portion = isset($args['portion']) && trim((string) $args['portion']) !== '' ? (string) $args['portion'] : null;

        if (! in_array($mode, ['percent', 'amount', 'set'], true)) {
            $plan->errors[] = 'mode percent, amount veya set olmalı.';
        }
        if (! is_numeric($value) || (float) $value == 0.0 && $mode !== 'set') {
            $plan->errors[] = 'value sayısal ve (set dışında) sıfırdan farklı olmalı.';
        } elseif ($mode === 'percent' && ((float) $value < -90 || (float) $value > 1000)) {
            $plan->errors[] = 'percent -90 ile 1000 arasında olmalı.';
        } elseif ($mode === 'amount' && abs((float) $value) > self::MAX_PRICE) {
            $plan->errors[] = 'amount çok büyük.';
        } elseif ($mode === 'set' && ! self::validPrice($value)) {
            $plan->errors[] = 'set için geçersiz fiyat (0\'dan büyük, en çok 2 ondalık).';
        }
        if ($mode === 'set' && $portion === null) {
            $plan->errors[] = 'mode=set için portion belirtilmeli (tüm porsiyonlara aynı fiyat yazmak engellendi).';
        }
        if ($rounding !== null && ! in_array($rounding, [0.5, 1.0, 5.0, 10.0], true)) {
            $plan->errors[] = 'rounding 0.5, 1, 5 veya 10 olmalı.';
        }
        if (empty($args['product_ids']) && empty($args['category_id'])) {
            $plan->errors[] = 'En az bir filtre gerekli: category_id veya product_ids (filtresiz toplu fiyat değişimi kapalı).';
        }

        $storeRefs = $args['store'] ?? null;
        $resolved = $storeRefs === null || $storeRefs === [] || $storeRefs === ''
            ? $this->stores->resolve('all')
            : $this->stores->resolve($storeRefs);
        array_push($plan->errors, ...$resolved['errors']);

        $selected = $this->selector->select($args['product_ids'] ?? null, isset($args['category_id']) ? (int) $args['category_id'] : null);
        if (! $plan->hasErrors()) {
            array_push($plan->errors, ...$selected['errors']);
        }

        if ($plan->hasErrors()) {
            return $plan;
        }

        $explicitStores = $storeRefs !== null && $storeRefs !== [] && $storeRefs !== '';
        $plan->notes[] = 'Mod: '.$mode.' '.$value.($mode === 'percent' ? '%' : ' TL').($rounding ? " · yuvarlama: {$rounding}" : '')
            .' · Porsiyon: '.($portion ?? 'tüm aktif porsiyonlar')
            .' · Mağaza kapsamı: '.($explicitStores && ! $resolved['all'] ? $resolved['stores']->pluck('name')->implode(', ') : 'TÜM mağazalar');

        $v = (float) $value;
        $compute = function (float $old) use ($mode, $v, $rounding): float {
            $new = match ($mode) {
                'percent' => $old * (1 + $v / 100),
                'amount' => $old + $v,
                default => $v,
            };
            if ($rounding) {
                $new = round($new / $rounding) * $rounding;
            }

            return round($new, 2);
        };

        $this->build($plan, $selected['products'], $resolved['stores'], $portion, $compute, (bool) ($args['allow_large_change'] ?? false), true);

        return $plan;
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  (callable(float): float)  $compute
     */
    private function build(ChangePlan $plan, Collection $products, Collection $stores, ?string $portionName, callable $compute, bool $allowLarge, bool $storeScopeLoose): void
    {
        $storeIds = $stores->pluck('id');
        $portions = StoreProductPortion::whereIn('product_id', $products->pluck('id'))
            ->whereIn('store_id', $storeIds)
            ->orderBy('sort_order')->orderBy('id')
            ->get()->groupBy(fn ($p) => $p->product_id.'-'.$p->store_id);

        $threshold = (float) config('mcp_admin.large_change_percent', 50);
        $inactiveSkipped = 0;

        foreach ($products as $product) {
            foreach ($stores as $store) {
                $group = $portions->get($product->id.'-'.$store->id, collect());
                $where = "{$product->name} / {$store->name}";

                if ($group->isEmpty()) {
                    // Birden çok mağaza kapsamında ürünün olmadığı mağazalar gürültü olmasın.
                    if (! $storeScopeLoose || $stores->count() === 1) {
                        $plan->skipped[] = "{$where}: porsiyon bulunamadı.";
                    }

                    continue;
                }

                if ($portionName !== null) {
                    $matches = $group->filter(fn ($p) => self::normName($p->name) === self::normName($portionName))->values();

                    if ($matches->isEmpty()) {
                        $plan->skipped[] = "{$where}: porsiyon bulunamadı (\"{$portionName}\").";

                        continue;
                    }
                    if ($matches->count() > 1) {
                        $plan->errors[] = "{$where}: \"{$portionName}\" adıyla birden çok porsiyon var; belirsiz.";

                        continue;
                    }
                    $candidates = $matches;
                } else {
                    $candidates = $group;
                }

                foreach ($candidates as $p) {
                    if (! $p->is_active) {
                        $inactiveSkipped++;

                        continue;
                    }

                    $old = round((float) $p->price, 2);
                    $new = $compute($old);

                    if (! self::validPrice($new)) {
                        $plan->errors[] = "{$where} / {$p->name}: hesaplanan yeni fiyat geçersiz ({$new}).";

                        continue;
                    }
                    if (abs($new - $old) < 0.005) {
                        $plan->skipped[] = "{$where} / {$p->name}: fiyat zaten ".number_format($old, 2, '.', '').' (değişiklik yok).';

                        continue;
                    }

                    $pct = $old > 0 ? ($new - $old) / $old * 100 : 0;
                    if (abs($pct) > $threshold && ! $allowLarge) {
                        $plan->errors[] = sprintf('%s / %s: %s → %s (%+.1f%%) büyük değişim; onay için allow_large_change=true gerekli.', $where, $p->name, number_format($old, 2, '.', ''), number_format($new, 2, '.', ''), $pct);
                    }

                    $plan->addChange([
                        'model' => 'store_product_portions', 'id' => $p->id, 'field' => 'price',
                        'before' => number_format($old, 2, '.', ''), 'after' => number_format($new, 2, '.', ''),
                        'product' => $product->name, 'store' => $store->name, 'portion' => $p->name,
                        'product_id' => $product->id, 'store_id' => $store->id, 'percent' => round($pct, 1),
                    ]);
                }
            }
        }

        if ($inactiveSkipped > 0) {
            $plan->skipped[] = "{$inactiveSkipped} pasif porsiyon atlandı (yalnızca aktif porsiyonların fiyatı değişir).";
        }

        $this->campaignWarnings($plan);

        $max = (int) config('mcp_admin.max_rows_per_call', 200);
        if (count($plan->changes) > $max) {
            $plan->errors[] = 'Tek çağrıda en fazla '.$max.' satır değişebilir; '.count($plan->changes).' satır bulundu. Kapsamı daraltın.';
        }
    }

    private function portionNotFoundEverywhere(ChangePlan $plan): bool
    {
        foreach ($plan->skipped as $s) {
            if (str_contains($s, 'porsiyon bulunamadı')) {
                return true;
            }
        }

        return false;
    }

    /** Aktif kampanyası olan ürünler için uyarı: kampanya fiyatı bu değişiklikle güncellenmez. */
    private function campaignWarnings(ChangePlan $plan): void
    {
        if ($plan->changes === []) {
            return;
        }

        $productIds = collect($plan->changes)->pluck('product_id')->unique()->all();
        $storeIds = collect($plan->changes)->pluck('store_id')->unique()->all();
        $now = now();

        $campaigns = Campaign::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $now))
            ->whereHas('items', fn ($q) => $q->whereIn('product_id', $productIds))
            ->whereHas('stores', fn ($q) => $q->whereIn('stores.id', $storeIds)->where('campaign_store.is_active', true))
            ->with(['items', 'stores'])
            ->get();

        $seen = [];
        foreach ($plan->changes as $c) {
            foreach ($campaigns as $campaign) {
                $inStore = $campaign->stores->contains(fn ($s) => $s->id === $c['store_id'] && $s->pivot->is_active);
                $item = $campaign->items->first(fn ($i) => $i->product_id === $c['product_id']
                    && ($i->store_product_portion_id === null || $i->store_product_portion_id === $c['id']));

                if (! $inStore || ! $item) {
                    continue;
                }

                $key = $c['product_id'].'-'.$c['store_id'].'-'.$campaign->id;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $plan->warnings[] = "⚠ {$c['product']} / {$c['store']}: \"{$campaign->display_title}\" kampanyasında; kampanya fiyatı bu değişiklikle otomatik GÜNCELLENMEZ.";
            }
        }
    }
}
