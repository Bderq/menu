<?php

namespace Tests\Feature;

use App\Enums\CampaignType;
use App\Models\Campaign;
use App\Models\CampaignItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProductPortion;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The public menu used to run ~300 queries per page (one stores-pivot query and one portions query
 * per product). These tests pin the payload and prove the query count no longer grows with the menu size.
 */
class MenuServiceQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Store $other;

    private Category $sub;

    private int $sort = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create(['name' => 'G', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $this->other = Store::create(['name' => 'F', 'slug' => 'floyd', 'theme_color' => '#ffb000']);

        $root = Category::create(['name' => 'Yiyecek', 'slug' => 'yiyecek', 'type' => 'food', 'sort_order' => 1]);
        $group = Category::create(['name' => 'Ana', 'slug' => 'ana', 'parent_id' => $root->id, 'type' => 'food', 'sort_order' => 1]);
        $this->sub = Category::create(['name' => 'Burgerler', 'slug' => 'burgerler', 'parent_id' => $group->id, 'type' => 'food', 'sort_order' => 1]);
    }

    /** @param array<string,float> $portions name => price */
    private function product(string $name, array $portions, array $pivot = [], ?Store $store = null): Product
    {
        $store ??= $this->store;
        $product = Product::create(['category_id' => $this->sub->id, 'name' => $name, 'is_active' => true, 'sort_order' => $this->sort]);

        $store->products()->attach($product->id, array_merge(['is_active' => true, 'is_featured' => false, 'sort_order' => $this->sort++], $pivot));

        $i = 0;
        foreach ($portions as $portionName => $price) {
            StoreProductPortion::create([
                'store_id' => $store->id, 'product_id' => $product->id,
                'name' => $portionName, 'price' => $price, 'is_active' => true, 'sort_order' => $i++,
            ]);
        }

        return $product;
    }

    /** @return array{0: array, 1: int} menu data and the number of queries it took */
    private function build(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = app(MenuService::class)->getFormattedMenuData($this->store->fresh());
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$data, $queries];
    }

    private function itemNames(array $menu): array
    {
        $names = [];
        foreach ($menu['food'] as $group) {
            if (str_starts_with((string) $group['id'], 'best-sellers')) {
                continue;
            }
            foreach ($group['subcategories'] as $sub) {
                foreach ($sub['items'] as $item) {
                    $names[] = $item['name'];
                }
            }
        }

        return $names;
    }

    public function test_payload_has_prices_options_order_and_hides_inactive_or_other_store_products(): void
    {
        $this->product('Burger', ['Standart' => 100], ['sort_order' => 2]);
        $this->product('Pizza', ['Küçük' => 80, 'Büyük' => 120], ['sort_order' => 1]);
        $this->product('Pasif', ['Standart' => 10], ['is_active' => false]);
        $this->product('Başka Şube', ['Standart' => 10], [], $this->other);
        $this->product('Favori', ['Standart' => 50], ['is_featured' => true, 'sort_order' => 3]);

        [$menu] = $this->build();

        // store pivot sort_order decides the order; inactive and other-store products are hidden
        $this->assertSame(['Pizza', 'Burger', 'Favori'], $this->itemNames($menu));

        $pizza = $menu['food'][1]['subcategories'][0]['items'][0];
        $this->assertSame(80.0, $pizza['price']);
        $this->assertSame([['id' => $pizza['options'][0]['id'], 'name' => 'Küçük', 'price' => 80.0], ['id' => $pizza['options'][1]['id'], 'name' => 'Büyük', 'price' => 120.0]], $pizza['options']);

        $burger = $menu['food'][1]['subcategories'][0]['items'][1];
        $this->assertSame(100.0, $burger['price']);
        $this->assertNull($burger['options']);

        // the featured product shows up first, in the best-sellers group
        $this->assertSame('best-sellers-yiyecek', $menu['food'][0]['id']);
        $this->assertSame('Favori', $menu['food'][0]['subcategories'][0]['items'][0]['name']);
    }

    public function test_query_count_does_not_grow_with_the_number_of_products(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->product("Ürün $i", ['Standart' => 10 + $i]);
        }
        [, $few] = $this->build();

        for ($i = 3; $i < 18; $i++) {
            $this->product("Ürün $i", ['Standart' => 10 + $i, 'Büyük' => 20 + $i]);
        }
        [$menu, $many] = $this->build();

        $this->assertCount(18, $this->itemNames($menu));
        $this->assertSame($few, $many, "Query count grew with the menu: $few queries for 3 products, $many for 18.");
        $this->assertLessThan(40, $many);
    }

    public function test_campaign_gallery_is_batched_and_still_skips_products_missing_from_the_store(): void
    {
        Category::create(['name' => 'Kampanya', 'slug' => 'kampanya', 'type' => 'campaign', 'sort_order' => 9]);

        $campaign = Campaign::create(['name' => 'Bira', 'display_title' => 'Bira Günü', 'type' => CampaignType::COLLECTIVE, 'is_active' => true]);
        $campaign->stores()->attach($this->store->id, ['is_active' => true]);

        $inStore = $this->product('Efes', ['Standart' => 60, 'Şişe' => 90]);
        $elsewhere = $this->product('Tuborg', ['Standart' => 55], [], $this->other);
        CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $inStore->id, 'sort' => 0]);
        CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $elsewhere->id, 'sort' => 1]);

        [$menu, $few] = $this->build();

        $group = $menu['campaign'][0];
        $this->assertSame('camp-'.$campaign->id, $group['id']);
        $items = $group['subcategories'][0]['items'];
        $this->assertCount(1, $items, 'A product with no store_products row for this store must stay out of the gallery.');
        $this->assertSame('Efes', $items[0]['name']);
        $this->assertSame(60.0, $items[0]['price']);
        $this->assertCount(2, $items[0]['options']);

        // more campaign products must not add queries
        for ($i = 0; $i < 10; $i++) {
            $p = $this->product("Bira $i", ['Standart' => 40 + $i]);
            CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $p->id, 'sort' => 2 + $i]);
        }
        [$menu, $many] = $this->build();

        $this->assertCount(11, $menu['campaign'][0]['subcategories'][0]['items']);
        $this->assertSame($few, $many, "Campaign gallery added queries per product: $few vs $many.");
    }

    public function test_campaign_key_is_present_even_without_a_campaign_category(): void
    {
        $this->product('Burger', ['Standart' => 100]);

        [$menu] = $this->build();

        $this->assertArrayHasKey('campaign', $menu);
        $this->assertSame([], $menu['campaign']);
    }
}
