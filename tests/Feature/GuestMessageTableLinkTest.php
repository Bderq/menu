<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisitor;
use App\Models\GuestMessage;
use App\Models\SongRequest;
use App\Models\Store;
use App\Models\StoreTable;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GuestMessageTableLinkTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    public function test_message_submitted_from_a_qrd_table_records_visit_and_table(): void
    {
        // phpunit.xml sets QUEUE_CONNECTION=sync but does NOT override the
        // real TELEGRAM_BOT_TOKEN/GEMINI_API_KEY (only DB/queue) — without
        // this fake, dispatching ProcessGuestMessage here runs it inline and
        // sends a real Telegram message to the real bot. (Found the hard way:
        // this test's content really did land in the live "Görükle" group,
        // repeatedly, across several test runs this session.)
        Queue::fake();

        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $table = StoreTable::create(['store_id' => $store->id, 'name' => 'Masa 7']);

        // Load the menu through the table's QR link first, exactly like a real
        // scan would, so TrackVisitor attaches table_id to the visit.
        $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')
            ->withHeader('User-Agent', self::UA)
            ->withCredentials()
            ->get("/{$store->slug}?masa={$table->qr_token}")
            ->assertOk();

        $visitorUuid = Visitor::first()->uuid;

        $response = $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, $visitorUuid)
            ->withHeader('User-Agent', self::UA)
            ->withCredentials()
            ->postJson("/api/{$store->slug}/message", ['content' => 'Massive Attack çalar mısınız?'])
            ->assertCreated();

        $message = GuestMessage::firstOrFail();
        $this->assertSame(Visit::first()->id, $message->visit_id);
        $this->assertSame($table->id, $message->table_id);
        $this->assertSame('🪑 Masa: Masa 7', $message->telegramTableLine());
        Queue::assertPushed(\App\Jobs\ProcessGuestMessage::class);
    }

    public function test_message_without_a_table_reports_unknown_in_telegram_line(): void
    {
        $message = GuestMessage::create([
            'store_id' => Store::create(['name' => 'Floyd', 'slug' => 'floyd', 'theme_color' => '#000'])->id,
            'ip_address' => '127.0.0.1',
            'content' => 'Test message',
        ]);

        $this->assertNull($message->table_id);
        $this->assertSame('🪑 Masa: Bilinmiyor', $message->telegramTableLine());
    }

    public function test_song_request_telegram_text_includes_table_line_via_guest_message(): void
    {
        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $table = StoreTable::create(['store_id' => $store->id, 'name' => 'Masa 3']);

        $message = GuestMessage::create([
            'store_id' => $store->id,
            'table_id' => $table->id,
            'ip_address' => '127.0.0.1',
            'content' => 'Bohemian Rhapsody çalar mısınız?',
        ]);

        $request = SongRequest::create([
            'guest_message_id' => $message->id,
            'store_id' => $store->id,
            'artist' => 'Queen',
            'title' => 'Bohemian Rhapsody',
            'candidates' => [],
            'status' => SongRequest::STATUS_PENDING,
        ]);

        $this->assertStringContainsString('🪑 Masa: Masa 3', $request->telegramText());
    }
}
