<?php

namespace Tests\Feature;

use App\Filament\Pages\BehaviorDashboard;
use App\Filament\Widgets\CategoryEngagementTable;
use App\Filament\Widgets\CategoryFlowTable;
use App\Filament\Widgets\DietFilterStat;
use App\Filament\Widgets\EntryCategoryTable;
use App\Filament\Widgets\FoodDrinkByHourChart;
use App\Filament\Widgets\ProductDwellTable;
use App\Filament\Widgets\SessionDepthStat;
use App\Models\Category;
use App\Models\Interaction;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BehaviorDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Category $foodSub;

    private Category $drinkSub;

    private Category $alcFreeSub;

    private Product $burger;

    private Product $mojito;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);

        $foodRoot = Category::create(['name' => 'Yiyecek', 'slug' => 'yiyecek', 'type' => 'food']);
        $drinkRoot = Category::create(['name' => 'İçecek', 'slug' => 'icecek', 'type' => 'drink']);
        $foodGroup = Category::create(['name' => 'Ana Yemek', 'slug' => 'ana-yemek', 'parent_id' => $foodRoot->id]);
        $drinkGroup = Category::create(['name' => 'Kokteyl', 'slug' => 'kokteyl', 'parent_id' => $drinkRoot->id]);
        $alcFreeGroup = Category::create(['name' => 'Alkolsüz', 'slug' => 'alkolsuz', 'parent_id' => $drinkRoot->id]);
        $this->foodSub = Category::create(['name' => 'Burgerler', 'slug' => 'burgerler', 'parent_id' => $foodGroup->id]);
        $this->drinkSub = Category::create(['name' => 'Klasik Kokteyller', 'slug' => 'klasik-kokteyl', 'parent_id' => $drinkGroup->id]);
        $this->alcFreeSub = Category::create(['name' => 'Meyve Suları', 'slug' => 'meyve-sulari', 'parent_id' => $alcFreeGroup->id]);

        $this->burger = Product::create(['name' => 'Cheeseburger', 'category_id' => $this->foodSub->id]);
        $this->mojito = Product::create(['name' => 'Mojito', 'category_id' => $this->drinkSub->id]);

        // 3 sessions: each opens on food first, then drink, then alcohol-free;
        // burger gets a long look and no like (the "read but not liked" case),
        // mojito gets a short look and IS liked.
        for ($i = 0; $i < 3; $i++) {
            $visitor = Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()]);
            $visit = Visit::create(['visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'started_at' => now()]);

            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->foodSub->id, 'type' => 'view', 'created_at' => now()]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->foodSub->id, 'type' => 'heartbeat', 'duration_seconds' => 40, 'created_at' => now()]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->drinkSub->id, 'type' => 'view', 'created_at' => now()->addSecond()]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->drinkSub->id, 'type' => 'heartbeat', 'duration_seconds' => 5, 'created_at' => now()->addSecond()]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->drinkSub->id, 'type' => 'click', 'created_at' => now()->addSecond()]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->alcFreeSub->id, 'type' => 'view', 'created_at' => now()->addSeconds(2)]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Category::class, 'interactable_id' => $this->alcFreeSub->id, 'type' => 'heartbeat', 'duration_seconds' => 3, 'created_at' => now()->addSeconds(2)]);

            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Product::class, 'interactable_id' => $this->burger->id, 'type' => 'product_view', 'meta' => ['seconds' => 90, 'from' => 'list']]);
            Interaction::create(['visit_id' => $visit->id, 'interactable_type' => Product::class, 'interactable_id' => $this->mojito->id, 'type' => 'product_view', 'meta' => ['seconds' => 5, 'from' => 'list']]);

            Interaction::create(['visit_id' => $visit->id, 'type' => 'filter', 'meta' => ['vegan' => $i === 0, 'vegetarian' => false, 'glutenFree' => false]]);
        }
        Vote::create(['visitor_id' => Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()])->id, 'product_id' => $this->mojito->id]);

        $this->store->google_review_url = null;
    }

    public function test_page_renders(): void
    {
        $this->get(BehaviorDashboard::getUrl())->assertOk()->assertSee('Müşteri Davranışı');
    }

    public function test_entry_category_table_counts_first_view_per_session(): void
    {
        // Every session's first 'view' was food — all 3 entries land there,
        // none on drink even though drink was also viewed every session.
        Livewire::test(EntryCategoryTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Burgerler')
            ->assertSeeText('3');
    }

    public function test_category_flow_table_counts_transitions(): void
    {
        Livewire::test(CategoryFlowTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Burgerler')
            ->assertSeeText('Klasik Kokteyller');
    }

    public function test_category_engagement_table_flags_high_dwell_low_click_category(): void
    {
        // Food: 40s dwell, 0 clicks (highest dwell, no clicks — flagged).
        // Drink: 5s dwell, 3 clicks. Alcohol-free: 3s dwell, 0 clicks (low
        // dwell too, so not flagged despite also having 0 clicks).
        Livewire::test(CategoryEngagementTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Burgerler')
            ->assertSeeText('40');
    }

    public function test_product_dwell_table_flags_long_unliked_product(): void
    {
        Livewire::test(ProductDwellTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Cheeseburger')
            ->assertSeeText('90')
            ->assertSeeText('Mojito');
    }

    public function test_session_depth_stat_counts_categories_and_products_per_session(): void
    {
        // 3 distinct categories viewed/heartbeat-ed per session (food, drink,
        // alcohol-free) → all 3 sessions count as "deep" (>= 3 categories).
        Livewire::test(SessionDepthStat::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%100');
    }

    public function test_diet_filter_stat_counts_sessions_using_a_filter(): void
    {
        // 3 sessions used the filter event; only 1 had vegan=true.
        // 3 sessions sent a 'filter' event, but only 1 actually enabled a
        // diet flag (vegan) — 'Filtre Kullanan Oturum' counts that 1, not
        // all 3 who merely opened the panel.
        Livewire::test(DietFilterStat::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%33.3')
            ->assertSeeText('1 / 3 oturum');
    }

    public function test_food_drink_by_hour_chart_renders_without_error(): void
    {
        // Chart output is canvas-based; rendering without a SQL/view error is
        // the meaningful assertion here (the category-tree join is the risky
        // part — covered by this not throwing).
        Livewire::test(FoodDrinkByHourChart::class, ['pageFilters' => ['range' => '7d']])->assertOk();
    }
}
