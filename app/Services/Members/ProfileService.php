<?php

namespace App\Services\Members;

use App\Models\DartPlayer;
use App\Models\Member;
use App\Models\SongRequest;
use App\Models\Vote;
use Illuminate\Support\Facades\DB;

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
            'darts' => $this->darts($member),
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

    /**
     * Dart record: only matches that were finished with two or more members in them
     * (`counts_for_stats`). The head-to-head table comes from two-player matches alone,
     * and the opponent's name is their nickname right now ("Eski üye" once deleted).
     *
     * @return array<string, mixed>
     */
    private function darts(Member $member): array
    {
        $totals = DartPlayer::query()
            ->where('dart_players.member_id', $member->id)
            ->join('dart_matches', 'dart_matches.id', '=', 'dart_players.dart_match_id')
            ->where('dart_matches.counts_for_stats', true)
            ->selectRaw("count(*) as matches,
                count(*) filter (where dart_players.result = 'won') as wins,
                coalesce(sum(dart_players.points_scored), 0) as points,
                coalesce(sum(dart_players.darts_thrown), 0) as darts,
                coalesce(max(dart_players.max_checkout), 0) as best_checkout,
                coalesce(sum(dart_players.c180), 0) as c180,
                coalesce(sum(dart_players.doubles), 0) as doubles,
                coalesce(sum(dart_players.triples), 0) as triples,
                coalesce(sum(dart_players.bulls), 0) as bulls,
                coalesce(sum(dart_players.misses), 0) as misses")
            ->first();

        $opponents = DB::table('dart_players as me')
            ->join('dart_matches as m', 'm.id', '=', 'me.dart_match_id')
            ->join('dart_players as opp', function ($join) {
                $join->on('opp.dart_match_id', '=', 'm.id')->whereColumn('opp.id', '!=', 'me.id');
            })
            ->leftJoin('members as om', 'om.id', '=', 'opp.member_id')
            ->where('me.member_id', $member->id)
            ->where('m.counts_for_stats', true)
            ->where('m.player_count', 2)
            ->groupBy('opp.member_id', 'om.nickname')
            ->selectRaw("om.nickname as nickname,
                count(*) filter (where me.result = 'won') as won,
                count(*) as games")
            ->orderByDesc('games')
            ->orderBy('om.nickname')
            ->get()
            ->map(fn ($row) => [
                'opponent' => $row->nickname ?: 'Eski üye',
                'won' => (int) $row->won,
                'lost' => (int) $row->games - (int) $row->won,
            ])
            ->all();

        return [
            'matches' => (int) $totals->matches,
            'wins' => (int) $totals->wins,
            'avg' => $totals->darts > 0 ? round($totals->points / $totals->darts * 3, 1) : null,
            'best_checkout' => (int) $totals->best_checkout,
            'c180' => (int) $totals->c180,
            'doubles' => (int) $totals->doubles,
            'triples' => (int) $totals->triples,
            'bulls' => (int) $totals->bulls,
            'misses' => (int) $totals->misses,
            'opponents' => $opponents,
        ];
    }
}
