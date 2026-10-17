<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\SongVoteService;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendSongDislikeAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $storeId,
        public string $trackKey,
        public string $trackName,
        public string $artist,
    ) {}

    public function handle(SongVoteService $votes, TelegramService $telegram): void
    {
        $store = Store::find($this->storeId);

        if (! $store) {
            return;
        }

        $minutes = (int) config('songs.dislike_alert_window_minutes', 30);
        $recent = $votes->recent($store, $this->trackKey, $minutes);
        $e = fn (string $s) => TelegramService::escape($s);

        $text = "👎 <b>{$e($store->name)}</b> - Şarkı Geri Bildirimi\n\n"
            ."<b>{$e($this->artist)} – {$e($this->trackName)}</b> çalarken son {$minutes} dakikada "
            ."{$recent['dislikes']} kişi beğenmedi, {$recent['likes']} kişi beğendi.";

        try {
            $telegram->sendMessage($text);
        } catch (\Throwable $e) {
            // A failed notification must never surface to (or fail) the guest's vote.
            Log::warning('Song dislike alert failed: '.$e->getMessage());
        }
    }
}
