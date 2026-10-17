<?php

namespace App\Http\Controllers;

use App\Jobs\SendSongDislikeAlert;
use App\Models\Store;
use App\Services\SongVoteService;
use App\Services\SpotifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SongVoteController extends Controller
{
    public function store(Request $request, string $store_slug, SpotifyService $spotify, SongVoteService $votes)
    {
        $store = Store::where('slug', $store_slug)->firstOrFail();

        $data = $request->validate([
            'track_key' => ['required', 'string', 'max:64'],
            'vote' => ['required', 'integer', 'in:-1,0,1'],
        ]);

        $visitor = $votes->visitorFromRequest($request);

        if (! $visitor) {
            return response()->json(['message' => 'Ziyaretçi bulunamadı.'], 400);
        }

        // The server decides what is playing: a vote only counts for the track
        // Spotify reports right now, whatever key/name the client sends. A guest
        // who taps just as the song changes gets the new state back (409).
        $track = $spotify->getNowPlaying($store);
        $playingKey = ($track['is_playing'] ?? false) ? ($track['track_key'] ?? null) : null;

        if ($playingKey === null || $playingKey !== $data['track_key']) {
            return response()->json([
                'message' => 'Şarkı değişti.',
                'track_key' => $playingKey,
            ] + $votes->summary($store, $playingKey, $visitor->id), 409);
        }

        $votes->cast($store, $visitor, $track, (int) $data['vote']);

        if ((int) $data['vote'] === -1) {
            $this->maybeAlert($store, $track, $votes);
        }

        return response()->json(['track_key' => $playingKey] + $votes->summary($store, $playingKey, $visitor->id));
    }

    private function maybeAlert(Store $store, array $track, SongVoteService $votes): void
    {
        $threshold = (int) config('songs.dislike_alert_threshold', 3);
        $minutes = (int) config('songs.dislike_alert_window_minutes', 30);

        if ($threshold <= 0) {
            return;
        }

        $recent = $votes->recent($store, $track['track_key'], $minutes);

        if ($recent['dislikes'] < $threshold || $recent['dislikes'] <= $recent['likes']) {
            return;
        }

        // One alert per song per window, however many more dislikes follow.
        if (! Cache::add("song-dislike-alert:{$store->id}:{$track['track_key']}", 1, now()->addMinutes($minutes))) {
            return;
        }

        SendSongDislikeAlert::dispatch($store->id, $track['track_key'], $track['name'], $track['artist']);
    }
}
