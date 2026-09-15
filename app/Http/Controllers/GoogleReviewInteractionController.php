<?php

namespace App\Http\Controllers;

use App\Models\GoogleReviewInteraction;
use App\Models\Store;
use Illuminate\Http\Request;

class GoogleReviewInteractionController extends Controller
{
    public function store(Request $request, $store_slug)
    {
        $store = Store::where('slug', $store_slug)->firstOrFail();
        $visitorId = $request->tracking_visitor_id;

        if (! $visitorId) {
            return response()->json(['message' => 'Visitor not tracked'], 400);
        }

        // Server-side safety net for the localStorage mark (private browsing,
        // cleared storage, a second device): don't open a second "showed" for
        // the same person within 30 days, hand back the existing one instead.
        $interaction = GoogleReviewInteraction::where('visitor_id', $visitorId)
            ->where('store_id', $store->id)
            ->where('showed_at', '>=', now()->subDays(30))
            ->latest('showed_at')
            ->first();

        if (! $interaction) {
            $interaction = GoogleReviewInteraction::create([
                'visitor_id' => $visitorId,
                'store_id' => $store->id,
                'status' => 'showed',
                'showed_at' => now(),
            ]);
        }

        return response()->json([
            'id' => $interaction->id,
            'status' => $interaction->status,
        ]);
    }

    public function update(Request $request, $store_slug, $id)
    {
        $interaction = GoogleReviewInteraction::findOrFail($id);

        $request->validate([
            'status' => 'required|in:accepted,rejected,dismissed',
        ]);

        $interaction->update([
            'status' => $request->status,
            'responded_at' => now(),
        ]);

        return response()->json([
            'id' => $interaction->id,
            'status' => $interaction->status,
        ]);
    }

    public function googleClicked($store_slug, $id)
    {
        $interaction = GoogleReviewInteraction::findOrFail($id);

        // Whoever actually followed the link to Google is an "accepted" by
        // definition — regardless of what (if anything) was PATCHed before
        // this point. This is the fix for the funnel double-counting bug:
        // the frontend no longer sends 'dismissed' on this path at all, but
        // pin the status here too so no future change to that flow can
        // reintroduce it server-side.
        $interaction->update([
            'google_redirected' => true,
            'status' => 'accepted',
            'responded_at' => $interaction->responded_at ?? now(),
        ]);

        return response()->json([
            'id' => $interaction->id,
            'google_redirected' => $interaction->google_redirected,
            'status' => $interaction->status,
        ]);
    }
}
