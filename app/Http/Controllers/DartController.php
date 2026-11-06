<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\Darts\DartMatchService;
use App\Services\Members\MemberService;
use App\Services\Members\Membership;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The match screen (`/{store_slug}/dart`). 404 while the branch's `show_darts` flag is off. */
class DartController extends Controller
{
    public function index(Request $request, string $store_slug, DartMatchService $darts)
    {
        $store = Store::where('slug', $store_slug)->firstOrFail();
        abort_unless($store->show_darts, 404);

        [$visitor] = $darts->actor($request);
        $code = $request->query('oda');

        return Inertia::render('Dart/Index', [
            // Only what the screen needs: the Store row also holds Spotify credentials.
            'store' => $store->only(['id', 'name', 'slug', 'theme_color', 'logo_path']),
            'membership' => [
                'enabled' => Membership::enabled($request),
                'googleClientId' => config('members.google.client_id'),
            ],
            'member' => MemberService::publicPayload(MemberService::current($request) ?? $visitor?->member),
            'resumeCode' => $darts->resumeCode($store, $visitor),
            'prefillCode' => is_string($code) && preg_match('/^\d{4}$/', $code) ? $code : null,
        ]);
    }
}
