<?php

namespace App\Services;

use App\Models\GuestMessage;
use App\Models\SongRequest;
use App\Jobs\ProcessGuestMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TelegramCallbackHandler
{
    public function __construct(
        private readonly SpotifyService $spotify,
        private readonly TelegramService $telegram,
    ) {
    }

    /**
     * ".r" sent as a reply to one of the bot's notifications re-runs that guest message
     * through ProcessGuestMessage. The old notification is left untouched.
     */
    public function handleMessage(array $message): void
    {
        if (trim((string) ($message['text'] ?? '')) !== '.r') {
            return;
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        $replied = $message['reply_to_message'] ?? null;

        if ($chatId === '' || $chatId !== (string) config('services.telegram.chat_id')
            || !is_array($replied) || empty($replied['from']['is_bot'])) {
            return;
        }

        $telegramId = (int) ($replied['message_id'] ?? 0);
        $replyTo = (int) ($message['message_id'] ?? 0) ?: null;

        $guestMessage = GuestMessage::where('telegram_message_id', $telegramId)->first()
            ?? SongRequest::where('telegram_message_id', $telegramId)->first()?->guestMessage;

        if (!$guestMessage) {
            $this->telegram->sendMessage('⚠️ Bu mesaj yeniden işlenemiyor (kaydı bulunamadı).', null, $replyTo);
            return;
        }

        $songRequest = $guestMessage->songRequest;

        if ($songRequest && in_array($songRequest->status, [SongRequest::STATUS_QUEUED, SongRequest::STATUS_PROCESSING], true)) {
            $this->telegram->sendMessage('ℹ️ Bu istek zaten sıraya eklenmiş, yeniden işlenmedi.', null, $replyTo);
            return;
        }

        if (!Cache::add("tg-reprocess:{$guestMessage->id}", 1, 30)) {
            return;
        }

        $songRequest?->delete();

        ProcessGuestMessage::dispatchSync($guestMessage->fresh());
    }

    public function handle(array $callback): void
    {
        $callbackId = (string) $callback['id'];
        $user = trim(($callback['from']['first_name'] ?? '') . ' ' . ($callback['from']['last_name'] ?? '')) ?: 'Biri';

        if (preg_match('/^mb:(\d+):([ayn-])$/', (string) ($callback['data'] ?? ''), $m)) {
            $this->handleBan((int) $m[1], $m[2], $callbackId, (int) ($callback['message']['message_id'] ?? 0), $user);
            return;
        }

        if (!preg_match('/^sq:(\d+):(\d+|x)$/', (string) ($callback['data'] ?? ''), $m)) {
            $this->telegram->answerCallback($callbackId, '');
            return;
        }

        $songRequest = SongRequest::with(['store', 'guestMessage'])->find($m[1]);

        if (!$songRequest || !$songRequest->telegram_message_id) {
            $this->telegram->answerCallback($callbackId, 'İstek bulunamadı.');
            return;
        }

        // Atomic claim: only one concurrent press can move pending -> processing.
        $claimed = SongRequest::whereKey($songRequest->id)
            ->where('status', SongRequest::STATUS_PENDING)
            ->update(['status' => SongRequest::STATUS_PROCESSING]);

        if (!$claimed) {
            $this->telegram->answerCallback($callbackId, match ($songRequest->fresh()->status) {
                SongRequest::STATUS_QUEUED => 'Bu istek zaten sıraya eklendi.',
                SongRequest::STATUS_PROCESSING => 'Bu istek şu an başkası tarafından işleniyor.',
                default => 'Bu istek kapatılmış.',
            });
            return;
        }

        try {
            $this->process($songRequest, $m[2], $callbackId, $user);
        } finally {
            SongRequest::whereKey($songRequest->id)
                ->where('status', SongRequest::STATUS_PROCESSING)
                ->update(['status' => SongRequest::STATUS_PENDING]);
        }
    }

    private function process(SongRequest $songRequest, string $choice, string $callbackId, string $user): void
    {
        if ($choice === 'x') {
            $songRequest->update(['status' => SongRequest::STATUS_DISMISSED]);
            $this->telegram->editMessage(
                $songRequest->telegram_message_id,
                $songRequest->telegramText() . "\n\n✖ Yok sayıldı (" . TelegramService::escape($user) . ')'
            );
            $this->telegram->answerCallback($callbackId, 'Yok sayıldı.');
            return;
        }

        $candidate = $songRequest->candidates[(int) $choice] ?? null;

        if (!$candidate) {
            $this->telegram->answerCallback($callbackId, 'Geçersiz seçim.');
            return;
        }

        $result = $this->spotify->addToQueue($songRequest->store, $candidate['uri']);

        if (!$result['ok']) {
            $this->telegram->answerCallback($callbackId, match ($result['error']) {
                'no_device' => "Aktif Spotify cihazı yok — {$songRequest->store->name}'da müzik çalıyor mu?",
                'premium_required' => 'Bu Spotify hesabı Premium değil, sıraya ekleme yapılamıyor.',
                'unauthorized' => 'Spotify yetkisi eksik — mağazanın Spotify bağlantısını yenilemek gerekiyor.',
                default => 'Spotify hata verdi, tekrar dene.',
            }, alert: true);
            return;
        }

        $trackName = "{$candidate['artist']} – {$candidate['name']}";

        $songRequest->update([
            'status' => SongRequest::STATUS_QUEUED,
            'chosen_track_uri' => $candidate['uri'],
            'chosen_track_name' => $trackName,
            'queued_by' => $user,
            'queued_at' => now(),
        ]);

        $this->telegram->editMessage(
            $songRequest->telegram_message_id,
            $songRequest->telegramText()
                . "\n\n✅ Sıraya eklendi: <b>" . TelegramService::escape($trackName) . '</b>'
                . "\n" . TelegramService::escape($user) . ', ' . now()->format('H:i')
        );
        $this->telegram->answerCallback($callbackId, 'Sıraya eklendi ✅');
    }

    /**
     * "🚫 Engelle" under a guest message: a = ask for confirmation, y = ban, n = back out.
     * Only the buttons change; the message text stays as it was.
     */
    private function handleBan(int $guestMessageId, string $action, string $callbackId, int $telegramMessageId, string $user): void
    {
        $message = GuestMessage::with(['member', 'songRequest'])->find($guestMessageId);
        $member = $message?->member;

        if (!$member || !$telegramMessageId) {
            $this->telegram->answerCallback($callbackId, 'Üye bulunamadı.');
            return;
        }

        if ($action === '-' || ($action !== 'n' && $member->isBanned())) {
            $this->telegram->editReplyMarkup($telegramMessageId, $this->keyboardFor($message));
            $this->telegram->answerCallback($callbackId, "{$member->nickname} zaten engelli. Kaldırmak için admin paneli.");
            return;
        }

        if ($action === 'a') {
            $this->telegram->editReplyMarkup($telegramMessageId, [
                [['text' => "✅ Evet, {$member->nickname} engellensin", 'callback_data' => "mb:{$message->id}:y"]],
                [['text' => '↩️ Vazgeç', 'callback_data' => "mb:{$message->id}:n"]],
            ]);
            $this->telegram->answerCallback($callbackId, 'Emin misin?');
            return;
        }

        if ($action === 'y') {
            $member->update(['banned_at' => now()]);
            Log::info("Member {$member->id} ({$member->nickname}) banned from Telegram by {$user}", ['guest_message_id' => $message->id]);
        }

        $this->telegram->editReplyMarkup($telegramMessageId, $this->keyboardFor($message));
        $this->telegram->answerCallback($callbackId, $action === 'y'
            ? "{$member->nickname} engellendi. İstekleri artık gelmeyecek."
            : 'Vazgeçildi.');
    }

    /** The buttons this notification should show right now. */
    private function keyboardFor(GuestMessage $message): array
    {
        $songRequest = $message->songRequest;

        if ($songRequest?->isPending() && !empty($songRequest->candidates)) {
            return $songRequest->setRelation('guestMessage', $message)->telegramKeyboard();
        }

        return $message->telegramMemberRows();
    }
}
