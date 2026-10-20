<?php

namespace Tests\Feature;

use App\Models\GuestMessage;
use App\Models\SongRequest;
use App\Models\Store;
use App\Services\TelegramCallbackHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramReprocessTest extends TestCase
{
    use RefreshDatabase;

    private function reply(int $repliedTo, string $text = '.r', string $chat = '-100'): array
    {
        return [
            'message_id' => 900,
            'chat' => ['id' => $chat],
            'text' => $text,
            'reply_to_message' => ['message_id' => $repliedTo, 'from' => ['is_bot' => true]],
        ];
    }

    private function message(): GuestMessage
    {
        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);

        return GuestMessage::create(['store_id' => $store->id, 'content' => 'bir sey', 'ip_address' => '127.0.0.1', 'telegram_message_id' => 55]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.chat_id' => '-100', 'services.telegram.bot_token' => 'x', 'services.gemini.api_key' => null]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 777]])]);
    }

    public function test_dot_r_reply_resends_the_message_and_keeps_the_old_one(): void
    {
        $message = $this->message();

        app(TelegramCallbackHandler::class)->handleMessage($this->reply(55));

        Http::assertSentCount(1);
        $this->assertSame(777, $message->fresh()->telegram_message_id);
    }

    public function test_other_text_other_chat_or_unknown_message_is_ignored(): void
    {
        $this->message();
        $h = app(TelegramCallbackHandler::class);

        $h->handleMessage($this->reply(55, 'merhaba'));
        $h->handleMessage($this->reply(55, '.r', '-999'));

        Http::assertNothingSent();

        $h->handleMessage($this->reply(404));
        Http::assertSentCount(1); // only the "bulunamadı" notice
    }

    public function test_already_queued_request_is_not_reprocessed(): void
    {
        $message = $this->message();
        SongRequest::create(['guest_message_id' => $message->id, 'store_id' => $message->store_id, 'candidates' => [], 'status' => SongRequest::STATUS_QUEUED, 'telegram_message_id' => 55]);

        app(TelegramCallbackHandler::class)->handleMessage($this->reply(55));

        $this->assertNotNull($message->fresh()->songRequest);
        $this->assertSame(SongRequest::STATUS_QUEUED, $message->fresh()->songRequest->status);
        Http::assertSent(fn ($r) => str_contains($r['text'], 'zaten sıraya eklenmiş'));
    }
}
