<?php

namespace Tests\Feature\Members;

use App\Jobs\ProcessGuestMessage;
use App\Models\GuestMessage;
use App\Models\Member;
use App\Models\SongRequest;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramMemberTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'hook-secret';

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => 'bot',
            'services.telegram.chat_id' => '-100',
            'services.telegram.webhook_secret' => self::SECRET,
            'services.gemini.api_key' => 'g',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]]),
            // Gemini down → the message goes out as a plain notification.
            'generativelanguage.googleapis.com/*' => Http::response('unavailable', 503),
        ]);

        $this->store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
    }

    private function message(?Member $member): GuestMessage
    {
        return GuestMessage::create([
            'store_id' => $this->store->id,
            'ip_address' => '10.0.0.1',
            'content' => 'Ses biraz açılabilir mi acaba',
            'member_id' => $member?->id,
        ]);
    }

    private function kaptan(): Member
    {
        return Member::create(['google_sub' => '1', 'nickname' => 'Kaptan', 'nickname_key' => 'kaptan']);
    }

    private function press(GuestMessage $message, string $action)
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', self::SECRET)->postJson('/telegram/webhook', [
            'callback_query' => [
                'id' => 'cb1',
                'from' => ['first_name' => 'Ayşe'],
                'data' => "mb:{$message->id}:{$action}",
                'message' => ['message_id' => 77],
            ],
        ])->assertNoContent();
    }

    /** @return array<string, mixed>|null the last payload sent to this Telegram method */
    private function lastSent(string $method): ?array
    {
        $hit = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $r) => str_ends_with($r->url(), '/'.$method))
            ->last();

        return $hit?->data();
    }

    private function buttons(?array $payload): array
    {
        return collect($payload['reply_markup']['inline_keyboard'] ?? [])->flatten(1)->pluck('text')->all();
    }

    public function test_member_message_shows_nickname_and_ban_button(): void
    {
        ProcessGuestMessage::dispatchSync($this->message($this->kaptan()));

        $sent = $this->lastSent('sendMessage');
        $this->assertStringContainsString('👤 Kaptan · 🪑 Masa: Bilinmiyor', $sent['text']);
        $this->assertSame(['🚫 Engelle'], $this->buttons($sent));
    }

    public function test_guest_message_without_member_is_unchanged(): void
    {
        ProcessGuestMessage::dispatchSync($this->message(null));

        $sent = $this->lastSent('sendMessage');
        $this->assertStringNotContainsString('👤', $sent['text']);
        $this->assertArrayNotHasKey('reply_markup', $sent);
    }

    public function test_song_request_keyboard_ends_with_ban_row(): void
    {
        $message = $this->message($this->kaptan());
        $request = SongRequest::create([
            'guest_message_id' => $message->id,
            'store_id' => $this->store->id,
            'candidates' => [['artist' => 'Duman', 'name' => 'Bu Akşam', 'uri' => 'spotify:track:1']],
            'status' => SongRequest::STATUS_PENDING,
        ]);

        $rows = $request->telegramKeyboard();
        $this->assertSame('🚫 Engelle', end($rows)[0]['text']);
    }

    public function test_ban_asks_first_then_bans(): void
    {
        $member = $this->kaptan();
        $message = $this->message($member);

        $this->press($message, 'a');
        $this->assertSame(['✅ Evet, Kaptan engellensin', '↩️ Vazgeç'], $this->buttons($this->lastSent('editMessageReplyMarkup')));
        $this->assertNull($member->fresh()->banned_at);

        $this->press($message, 'y');
        $this->assertNotNull($member->fresh()->banned_at);
        $this->assertSame(['🚫 Kaptan engellendi'], $this->buttons($this->lastSent('editMessageReplyMarkup')));
        $this->assertStringContainsString('Kaptan engellendi', $this->lastSent('answerCallbackQuery')['text']);
    }

    public function test_backing_out_restores_the_buttons(): void
    {
        $member = $this->kaptan();
        $message = $this->message($member);

        $this->press($message, 'a');
        $this->press($message, 'n');

        $this->assertNull($member->fresh()->banned_at);
        $this->assertSame(['🚫 Engelle'], $this->buttons($this->lastSent('editMessageReplyMarkup')));
    }

    public function test_backing_out_of_a_song_request_brings_back_the_song_buttons(): void
    {
        $message = $this->message($this->kaptan());
        SongRequest::create([
            'guest_message_id' => $message->id,
            'store_id' => $this->store->id,
            'candidates' => [['artist' => 'Duman', 'name' => 'Bu Akşam', 'uri' => 'spotify:track:1']],
            'status' => SongRequest::STATUS_PENDING,
        ]);

        $this->press($message, 'n');

        $this->assertSame(['▶ Duman – Bu Akşam', '✖ Yok say', '🚫 Engelle'], $this->buttons($this->lastSent('editMessageReplyMarkup')));
    }

    public function test_message_without_member_cannot_be_banned(): void
    {
        $this->press($this->message(null), 'y');

        $this->assertSame('Üye bulunamadı.', $this->lastSent('answerCallbackQuery')['text']);
        $this->assertNull($this->lastSent('editMessageReplyMarkup'));
    }
}
