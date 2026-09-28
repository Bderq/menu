<?php

namespace Tests\Feature;

use App\Enums\CampaignType;
use App\Models\Campaign;
use App\Models\CampaignItem;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignItemOrderTest extends TestCase
{
    use RefreshDatabase;

    private ?Category $category = null;

    private function product(string $name): Product
    {
        $this->category ??= Category::create(['name' => 'İçecekler', 'slug' => 'icecekler', 'type' => 'drink']);

        return Product::create(['category_id' => $this->category->id, 'name' => $name, 'is_active' => true]);
    }

    public function test_items_are_returned_in_saved_sort_order_not_insertion_order(): void
    {
        $campaign = Campaign::create(['name' => 'Bira Kampanyası', 'display_title' => 'Bira Kampanyası', 'type' => CampaignType::COLLECTIVE, 'is_active' => true]);
        $malt = $this->product('Efes Malt');
        $pilsen = $this->product('Efes Pilsen');

        // Inserted Pilsen first (lower id) but saved order puts Malt first (sort=0).
        CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $pilsen->id, 'sort' => 1]);
        CampaignItem::create(['campaign_id' => $campaign->id, 'product_id' => $malt->id, 'sort' => 0]);

        $names = $campaign->fresh()->items->map(fn ($item) => $item->product->name)->all();

        $this->assertSame(['Efes Malt', 'Efes Pilsen'], $names);
    }

    public function test_migration_backfills_sort_from_existing_id_order_per_campaign(): void
    {
        $campaignA = Campaign::create(['name' => 'A', 'display_title' => 'A', 'type' => CampaignType::COLLECTIVE, 'is_active' => true]);
        $campaignB = Campaign::create(['name' => 'B', 'display_title' => 'B', 'type' => CampaignType::COLLECTIVE, 'is_active' => true]);
        $p1 = $this->product('P1');
        $p2 = $this->product('P2');
        $p3 = $this->product('P3');

        $a1 = CampaignItem::create(['campaign_id' => $campaignA->id, 'product_id' => $p1->id]);
        $a2 = CampaignItem::create(['campaign_id' => $campaignA->id, 'product_id' => $p2->id]);
        $b1 = CampaignItem::create(['campaign_id' => $campaignB->id, 'product_id' => $p3->id]);

        // Simulate rows created before the migration's default(0) by resetting sort,
        // then re-run the backfill statement the migration used.
        \Illuminate\Support\Facades\DB::table('campaign_items')->update(['sort' => 0]);
        \Illuminate\Support\Facades\DB::statement(<<<'SQL'
            UPDATE campaign_items
            SET sort = ranked.rn - 1
            FROM (
                SELECT id, row_number() OVER (PARTITION BY campaign_id ORDER BY id) AS rn
                FROM campaign_items
            ) ranked
            WHERE campaign_items.id = ranked.id
        SQL);

        $this->assertSame(0, $a1->fresh()->sort);
        $this->assertSame(1, $a2->fresh()->sort);
        $this->assertSame(0, $b1->fresh()->sort);
    }
}
