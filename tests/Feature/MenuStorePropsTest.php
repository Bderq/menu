<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuStorePropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_page_never_sends_spotify_credentials(): void
    {
        Store::create([
            'name' => 'G', 'slug' => 'gorukle', 'theme_color' => '#ffb000',
            'spotify_client_id' => 'client-id-xyz',
            'spotify_client_secret' => 'secret-xyz',
            'spotify_refresh_token' => 'refresh-xyz',
        ]);

        $response = $this->get('/gorukle')->assertOk();

        $response->assertInertia(fn ($page) => $page
            ->component('Menu/Index')
            ->where('store.slug', 'gorukle')
            ->where('store.theme_color', '#ffb000')
            ->has('store.show_darts')
            ->has('store.darts_maintenance')
            ->has('store.show_tobacco_notice')
            ->has('store.google_review_url')
            ->missing('store.spotify_client_id')
            ->missing('store.spotify_client_secret')
            ->missing('store.spotify_refresh_token'));

        $this->assertStringNotContainsString('secret-xyz', $response->getContent());
        $this->assertStringNotContainsString('refresh-xyz', $response->getContent());
    }
}
