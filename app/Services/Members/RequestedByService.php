<?php

namespace App\Services\Members;

use App\Models\SongRequest;
use App\Models\Store;
use Illuminate\Support\Facades\Cache;

/** Who asked for the song that's playing: the "🎤 Kaptan istedi" line. */
class RequestedByService
{
    /** A request only counts while its song could plausibly still be the one playing. */
    private const WINDOW_HOURS = 6;

    /**
     * @return array{requested_by: ?string, requested_by_me: bool}
     */
    public function forTrack(Store $store, ?string $trackUri, ?int $viewerMemberId): array
    {
        $requester = $trackUri ? $this->requester($store, $trackUri) : null;

        return [
            'requested_by' => $requester['nickname'] ?? null,
            'requested_by_me' => $requester !== null && $viewerMemberId !== null && $requester['member_id'] === $viewerMemberId,
        ];
    }

    /** @return array{member_id: int, nickname: string}|null */
    private function requester(Store $store, string $trackUri): ?array
    {
        // Every open menu polls every 10s; the answer only changes when a song is queued or someone is banned.
        return Cache::remember("song_requested_by:{$store->id}:{$trackUri}", 30, function () use ($store, $trackUri) {
            $member = SongRequest::where('store_id', $store->id)
                ->where('status', SongRequest::STATUS_QUEUED)
                ->where('chosen_track_uri', $trackUri)
                ->where('queued_at', '>=', now()->subHours(self::WINDOW_HOURS))
                ->latest('queued_at')
                ->first()
                ?->guestMessage
                ?->member;

            // Banned members and pre-membership requests stay anonymous.
            return $member && ! $member->isBanned() && $member->hasNickname()
                ? ['member_id' => $member->id, 'nickname' => $member->nickname]
                : null;
        });
    }
}
