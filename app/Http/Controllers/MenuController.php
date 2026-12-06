<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class MenuController extends Controller
{
    public function index(Request $request, $store_slug, \App\Services\MenuService $menuService)
    {
        $store = \App\Models\Store::where('slug', $store_slug)->firstOrFail();

        $menuData = \App\Services\MenuCache::remember($store, fn () => $menuService->getFormattedMenuData($store));

        $visitorId = $request->tracking_visitor_id;
        $member = \App\Services\Members\MemberService::current($request);
        $likedProductIds = $member
            ? \App\Models\Vote::where('member_id', $member->id)->pluck('product_id')->toArray()
            : ($visitorId ? \App\Models\Vote::where('visitor_id', $visitorId)->pluck('product_id')->toArray() : []);

        $visitCount = $visitorId
            ? \App\Models\Visit::where('visitor_id', $visitorId)
                ->where('store_id', $store->id)
                ->count()
            : 0;

        // Calculate distinct business days (Day starts at 06:00 AM) - PostgreSQL Syntax
        $visitDaysCount = $visitorId
            ? \App\Models\Visit::where('visitor_id', $visitorId)
                ->where('store_id', $store->id)
                ->selectRaw("DATE(started_at - INTERVAL '6 hours') as business_date")
                ->distinct()
                ->get()
                ->count()
            : 0;

        if ($request->has('test_review')) {
            $visitCount = max(2, $visitCount);
            $visitDaysCount = max(2, $visitDaysCount);
        }

        $activePoster = \App\Models\Poster::getActive($store);

        return Inertia::render('Menu/Index', [
            'menuData' => $menuData,
            // Only what the screen needs: the Store row also holds Spotify credentials (decrypted on serialise).
            'store' => $store->only([
                'id', 'name', 'slug', 'theme_color', 'logo_path',
                'show_darts', 'darts_maintenance', 'show_tobacco_notice',
                'google_review_url', 'google_review_question',
            ]),
            'likedProductIds' => $likedProductIds,
            'visitorId' => $visitorId,
            'visitCount' => $visitCount,
            'visitDaysCount' => $visitDaysCount,
            'activePoster' => $activePoster,
            'membership' => [
                'enabled' => \App\Services\Members\Membership::enabled($request),
                'googleClientId' => config('members.google.client_id'),
            ],
            'member' => \App\Services\Members\MemberService::publicPayload($member),
        ]);
    }

    public function nowPlaying(Request $request, $store_slug, \App\Services\SpotifyService $spotifyService, \App\Services\SongVoteService $songVotes, \App\Services\Members\RequestedByService $requestedBy)
    {
        try {
            $store = \App\Models\Store::where('slug', $store_slug)->firstOrFail();
            $track = $spotifyService->getNowPlaying($store);

            if ($track) {
                // This endpoint skips TrackVisitor (10s polling), so read the cookie visitor directly.
                $visitor = $songVotes->visitorFromRequest($request);
                $votes = $songVotes->summary(
                    $store,
                    $track['track_key'] ?? null,
                    $visitor?->id,
                );

                return $votes + $requestedBy->forTrack($store, $track['uri'] ?? null, $visitor?->member_id) + [
                    'track_key' => $track['track_key'] ?? null,
                    'artist' => $track['artist'] ?? 'Unknown',
                    'track' => $track['name'] ?? 'Unknown',
                    'album' => $track['album'] ?? '',
                    'duration' => $track['duration'] ?? '00:00',
                    'duration_ms' => $track['duration_ms'] ?? 0,
                    'progress_ms' => $track['progress_ms'] ?? 0,
                    'image' => $track['album_art'] ?? '',
                    'is_playing' => $track['is_playing'] ?? false,
                    'url' => $track['url'] ?? '',
                ];
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('NowPlaying fetch failed: ' . $e->getMessage());
        }

        return null;
    }
}
