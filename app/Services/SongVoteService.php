<?php

namespace App\Services;

use App\Http\Middleware\TrackVisitor;
use App\Models\SongVote;
use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SongVoteService
{
    /**
     * The cookie visitor (the functional identity also used for likes and poll
     * votes). Never the anonymous daily visitor, never a client-supplied id.
     */
    public function visitorFromRequest(Request $request): ?Visitor
    {
        $uuid = $request->cookie(TrackVisitor::COOKIE);

        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }

        return Visitor::where('uuid', $uuid)->where('is_anonymous', false)->first();
    }

    /**
     * @return array{likes: int, dislikes: int, my_vote: int}
     */
    public function summary(Store $store, ?string $trackKey, ?int $visitorId): array
    {
        if (! $trackKey) {
            return ['likes' => 0, 'dislikes' => 0, 'my_vote' => 0];
        }

        $counts = SongVote::query()
            ->where('store_id', $store->id)
            ->where('track_key', $trackKey)
            ->selectRaw('count(*) filter (where vote = 1) as likes, count(*) filter (where vote = -1) as dislikes')
            ->first();

        $mine = $visitorId
            ? (int) SongVote::where('store_id', $store->id)
                ->where('track_key', $trackKey)
                ->where('visitor_id', $visitorId)
                ->value('vote')
            : 0;

        return [
            'likes' => (int) $counts->likes,
            'dislikes' => (int) $counts->dislikes,
            'my_vote' => $mine,
        ];
    }

    /**
     * Set (1 / -1) or clear (0) the visitor's vote on the given track.
     *
     * @param  array{track_key: string, name: string, artist: string}  $track
     */
    public function cast(Store $store, Visitor $visitor, array $track, int $vote): void
    {
        $keys = [
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'track_key' => $track['track_key'],
        ];

        if ($vote === 0) {
            SongVote::where($keys)->delete();

            return;
        }

        SongVote::updateOrCreate($keys, [
            'track_name' => Str::limit($track['name'], 250, ''),
            'artist' => Str::limit($track['artist'], 250, ''),
            'vote' => $vote,
        ]);
    }

    /**
     * Likes/dislikes cast (or changed) within the last N minutes.
     *
     * @return array{likes: int, dislikes: int}
     */
    public function recent(Store $store, string $trackKey, int $minutes): array
    {
        $row = SongVote::query()
            ->where('store_id', $store->id)
            ->where('track_key', $trackKey)
            ->where('updated_at', '>=', now()->subMinutes($minutes))
            ->selectRaw('count(*) filter (where vote = 1) as likes, count(*) filter (where vote = -1) as dislikes')
            ->first();

        return ['likes' => (int) $row->likes, 'dislikes' => (int) $row->dislikes];
    }
}
