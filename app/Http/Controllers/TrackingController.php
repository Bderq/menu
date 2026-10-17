<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrackVisitor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TrackingController extends Controller
{
    public function hit(Request $request)
    {
        $visitId = $request->input('tracking_visit_id');

        if (! $visitId) {
            return response()->json(['error' => 'No visit session'], 400);
        }

        $models = config('analytics.interactable_models');

        $data = $request->validate([
            'type' => ['required', Rule::in(config('analytics.interaction_types'))],
            // Drawer/tab events have no target model at all; filter events may or may not
            // (active category, or none). id is only required when a model is given.
            'model' => ['nullable', Rule::in(array_keys($models))],
            'id' => ['nullable', 'required_with:model', 'integer', 'min:1'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:'.config('analytics.max_hit_duration', 60)],
            'meta' => ['nullable', 'array'],
            // Poster meta values are constrained (not just whitelisted by key) so
            // the column never holds free text.
            'meta.type' => ['nullable', Rule::in(\App\Models\Poster::TYPES)],
            'meta.slides' => ['nullable', 'integer', 'min:1', 'max:6'],
            'meta.index' => ['nullable', 'integer', 'min:0', 'max:5'],
            'meta.at' => ['nullable', 'integer', 'min:0', 'max:5'],
            'meta.via' => ['nullable', Rule::in(['x', 'end', 'cta'])],
        ]);

        // Only keys whitelisted for this type survive; anything else (and any
        // meta on a type with no whitelist) is dropped rather than stored.
        $allowedMetaKeys = config('analytics.interaction_meta.'.$data['type'], []);
        // Read from the raw input: validate() returns only keys that have a rule.
        $rawMeta = (array) $request->input('meta', []);
        $meta = ! empty($rawMeta) && $allowedMetaKeys
            ? (array_intersect_key($rawMeta, array_flip($allowedMetaKeys)) ?: null)
            : null;

        \App\Models\Interaction::create([
            'visit_id' => $visitId,
            'interactable_type' => isset($data['model']) ? $models[$data['model']] : null,
            'interactable_id' => $data['id'] ?? null,
            'type' => $data['type'],
            'duration_seconds' => $data['duration'] ?? 0,
            'meta' => $meta,
        ]);

        // Every hit is evidence the visit is still going, so this is the
        // simplest source of "session length" — direct end time instead of
        // summing heartbeats. The WHERE clause is the throttle: at most one
        // actual write per 60s per visit, no separate cache/lock needed.
        \App\Models\Visit::where('id', $visitId)
            ->where(function ($q) {
                $q->whereNull('ended_at')->orWhere('ended_at', '<', now()->subSeconds(60));
            })
            ->update(['ended_at' => now()]);

        return response()->json(['status' => 'success']);
    }

    public function fingerprint(Request $request)
    {
        // Fingerprinting is analytics: without consent nothing is read or stored.
        if ($request->cookie(TrackVisitor::CONSENT_COOKIE) !== '1') {
            return response()->noContent();
        }

        $visitorId = $request->input('tracking_visitor_id');
        $hash = $request->input('hash');

        if (! $visitorId || ! $hash) {
            return response()->json(['error' => 'Missing data'], 400);
        }

        // Find current visitor
        $visitor = \App\Models\Visitor::find($visitorId);
        if (! $visitor) {
            return response()->json(['error' => 'Visitor not found'], 404);
        }

        // Check if this fingerprint hash already exists for another visitor
        $existingVisitor = \App\Models\Visitor::where('fingerprint_hash', $hash)
            ->where('id', '!=', $visitorId)
            ->first();

        if ($existingVisitor) {
            // Found a match! We should "Restore" identity to the old one.
            // 1. Move the current visit (the one started during this incognito load) to the old visitor
            \App\Models\Visit::where('visitor_id', $visitorId)->update(['visitor_id' => $existingVisitor->id]);

            // 2. Delete the temporary visitor record created at the start of this request
            $visitor->delete();

            return response()->json([
                'status' => 'recovered',
                'uuid' => $existingVisitor->uuid,
                'message' => 'Identity merged',
            ])->withCookie(cookie()->forever('qr_menu_visitor_id', $existingVisitor->uuid));
        }

        // No existing found, just save the hash to current visitor
        if (! $visitor->fingerprint_hash) {
            $visitor->update(['fingerprint_hash' => $hash]);
        }

        return response()->json(['status' => 'saved']);
    }

    public function toggleVote(Request $request)
    {
        $visitorId = $request->input('tracking_visitor_id');
        $productId = $request->input('product_id');

        if (! $visitorId || ! $productId) {
            return response()->json(['error' => 'Missing data'], 400);
        }

        $member = \App\Services\Members\MemberService::current($request);

        // A member likes once across all of their devices.
        $vote = \App\Models\Vote::where($member ? 'member_id' : 'visitor_id', $member?->id ?? $visitorId)
            ->where('product_id', $productId)
            ->first();

        if ($vote) {
            $vote->delete();

            return response()->json(['status' => 'removed']);
        }

        // Silent ban: looks like it worked, counts for nothing.
        if ($member?->isBanned()) {
            return response()->json(['status' => 'added']);
        }

        if ($member) {
            // updateOrCreate: this phone may hold a like from someone else who used to be logged in on it.
            \App\Models\Vote::updateOrCreate(
                ['visitor_id' => $visitorId, 'product_id' => $productId],
                ['member_id' => $member->id],
            );
        } else {
            \App\Models\Vote::create(['visitor_id' => $visitorId, 'product_id' => $productId]);
        }

        return response()->json(['status' => 'added']);
    }
}
