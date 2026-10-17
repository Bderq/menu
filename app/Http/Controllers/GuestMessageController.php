<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessGuestMessage;
use App\Models\GuestMessage;
use App\Models\Store;
use App\Models\Visit;
use App\Services\Members\MemberService;
use Illuminate\Http\Request;

class GuestMessageController extends Controller
{
    public function store(Request $request, $store_slug)
    {
        $store = Store::where('slug', $store_slug)->firstOrFail();

        $request->validate([
            'content' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $ip = $request->ip();

        // TrackVisitor middleware (runs ahead of this route) merges the
        // resolved visit onto the request; it's null if the visit's 30-minute
        // window had already closed by the time this form was submitted.
        $visit = $request->input('tracking_visit_id')
            ? Visit::find($request->input('tracking_visit_id'))
            : null;

        $member = MemberService::current($request);

        $message = GuestMessage::create([
            'store_id' => $store->id,
            'visit_id' => $visit?->id,
            'table_id' => $visit?->table_id,
            'ip_address' => $ip,
            'content' => $request->content,
            ...($member ? [
                'member_id' => $member->id,
                // Silent ban: kept for the admin, never forwarded; the guest sees the usual success.
                'is_suppressed' => $member->isBanned(),
            ] : []),
        ]);

        if ($request->has('review_interaction_id')) {
            \App\Models\GoogleReviewInteraction::where('id', $request->review_interaction_id)
                ->update([
                    'feedback_submitted' => true,
                    'guest_message_id' => $message->id,
                ]);
        }

        if (! $message->is_suppressed) {
            ProcessGuestMessage::dispatch($message);
        }

        return response()->json([
            'message' => 'Mesajınız başarıyla iletildi.',
        ], 201);
    }
}
