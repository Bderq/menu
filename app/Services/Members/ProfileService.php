<?php

namespace App\Services\Members;

use App\Models\Member;
use App\Models\SongRequest;
use App\Models\Vote;

/**
 * A member's own profile. Only ever served to that member (see decisions.md,
 * "Profiller tamamen özel"): nothing here may be exposed for anyone else.
 */
class ProfileService
{
    public function for(Member $member): array
    {
        $played = SongRequest::query()
            ->where('status', SongRequest::STATUS_QUEUED)
            ->whereHas('guestMessage', fn ($q) => $q->where('member_id', $member->id));

        return [
            'nickname' => $member->nickname,
            'member_since' => $member->created_at->toIso8601String(),
            'stats' => [
                'requests' => $member->guestMessages()->count(),
                'played' => (clone $played)->count(),
                'likes' => Vote::where('member_id', $member->id)->count(),
            ],
            'played' => $played
                ->with('store:id,name')
                ->latest('queued_at')
                ->limit(10)
                ->get()
                ->map(fn (SongRequest $request) => [
                    'track' => $request->chosen_track_name,
                    'store' => $request->store?->name,
                    'at' => $request->queued_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }
}
