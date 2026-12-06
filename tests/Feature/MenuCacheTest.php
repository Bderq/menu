<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use App\Services\MenuCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MenuCacheTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Product $product;

    private StoreProductPortion $portion;

    protected function setUp(): void
    {
        parent::setUp();

        // phpunit.xml turns the menu cache off for every other test; these tests need it on.
        config(['menu_cache.ttl' => 30]);
        Cache::flush();

        $this->store = Store::create(['name' => 'G', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $root = Category::create(['name' => 'Yiyecek', 'slug' => 'yiyecek', 'type' => 'food', 'sort_order' => 1]);
        $group = Category::create(['name' => 'Ana', 'slug' => 'ana', 'parent_id' => $root->id, 'type' => 'food', 'sort_order' => 1]);
        $sub = Category::create(['name' => 'Burgerler', 'slug' => 'burgerler', 'parent_id' => $group->id, 'type' => 'food', 'sort_order' => 1]);

        $this->product = Product::create(['category_id' => $sub->id, 'name' => 'Burger', 'is_active' => true]);
        $this->store->products()->attach($this->product->id, ['is_active' => true, 'sort_order' => 0]);
        $this->portion = StoreProductPortion::create([
            'store_id' => $this->store->id, 'product_id' => $this->product->id,
            'name' => 'Standart', 'price' => 100, 'is_active' => true, 'sort_order' => 0,
        ]);
    }

    private function price(): float
    {
        $page = $this->get('/gorukle')->assertOk();
        $price = null;
        $page->assertInertia(function ($inertia) use (&$price) {
            $props = $inertia->toArray()['props'];
            $price = $props['menuData']['food'][0]['subcategories'][0]['items'][0]['price'];
        });

        return (float) $price;
    }

    public function test_second_request_is_served_from_the_cache_without_rebuilding_the_menu(): void
    {
        $this->assertSame(100.0, $this->price());

        // a write that fires no model event (like pivot sync() or DB::table()) stays invisible until the TTL ends
        DB::table('store_product_portions')->where('id', $this->portion->id)->update(['price' => 150]);

        $this->assertSame(100.0, $this->price(), 'The menu should come from the cache.');
    }

    public function test_saving_a_portion_through_the_model_clears_the_cache_at_once(): void
    {
        $this->assertSame(100.0, $this->price());

        $this->portion->update(['price' => 150]);

        $this->assertSame(150.0, $this->price());
    }

    public function test_changing_a_store_product_pivot_through_the_model_clears_the_cache(): void
    {
        $this->assertSame(100.0, $this->price());

        StoreProduct::where('store_id', $this->store->id)->firstOrFail()->update(['is_active' => false]);

        $this->get('/gorukle')->assertOk()->assertInertia(fn ($page) => $page
            ->where('menuData.food', []));
    }

    public function test_flush_makes_the_next_request_rebuild(): void
    {
        $this->assertSame(100.0, $this->price());
        DB::table('store_product_portions')->where('id', $this->portion->id)->update(['price' => 150]);

        MenuCache::flush();

        $this->assertSame(150.0, $this->price());
    }

    public function test_ttl_zero_disables_the_cache(): void
    {
        config(['menu_cache.ttl' => 0]);

        $this->assertSame(100.0, $this->price());
        DB::table('store_product_portions')->where('id', $this->portion->id)->update(['price' => 150]);

        $this->assertSame(150.0, $this->price());
    }

    public function test_each_store_has_its_own_cached_menu(): void
    {
        $other = Store::create(['name' => 'F', 'slug' => 'floyd', 'theme_color' => '#ffb000']);

        $this->assertSame(100.0, $this->price());

        // Floyd has no products: it must not receive Görükle's cached menu
        $this->get('/floyd')->assertOk()->assertInertia(fn ($page) => $page
            ->where('menuData.food', []));
    }
}
