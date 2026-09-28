<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_page_renders_without_opening_a_visit(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari/604.1')
            ->get('/gizlilik')
            ->assertOk()
            ->assertSee('Crash Turizm ve Gıda Sanayi ve Ticaret LTD ŞTİ')
            ->assertSee('Kot Kafe Dayanıklı Tüketim Malzemeleri ve Gıda Sanayi LTD ŞTİ')
            ->assertSee('crashtheroof16@gmail.com');

        $this->assertDatabaseCount('visitors', 0);
        $this->assertDatabaseCount('visits', 0);
    }
}
