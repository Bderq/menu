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

    public function test_membership_section_appears_only_once_membership_is_live(): void
    {
        $this->get('/gizlilik')->assertOk()->assertDontSee('Google ile giriş')->assertSee('mesaj limitinin çalışması', false);

        config(['members.enforce' => true]);

        $this->get('/gizlilik')
            ->assertOk()
            ->assertSee('Google ile giriş')
            ->assertSee('Adınızı ve e-postanızı yalnızca işletme yöneticileri görür', false)
            ->assertSee('Hesabımı sil')
            ->assertSee('üyelik verilerinin veri sorumlusu', false)
            ->assertSee('Üye girişinizin bu cihazda hatırlanması', false)
            ->assertDontSee('mesaj limitinin çalışması', false);
    }

    public function test_dart_data_is_disclosed_with_its_retention(): void
    {
        $this->get('/gizlilik')
            ->assertOk()
            ->assertSee('Dart maçı verisi')
            ->assertSee('her okun bölgesi ve çarpanı', false)
            ->assertSee('"Eski üye" olur', false)
            ->assertSee('30 gün sonra silinir')
            ->assertSee('Son güncelleme: 6 Kasım 2026');

        $this->assertSame('2026-11-06', config('members.privacy_notice_version'));
    }
}
