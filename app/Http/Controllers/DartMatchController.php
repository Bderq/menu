<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\Darts\DartException;
use App\Services\Darts\DartMatchService;
use App\Services\Members\Membership;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Thin JSON layer over DartMatchService. Every route 404s while the branch's `show_darts` flag is off. */
class DartMatchController extends Controller
{
    public function __construct(private readonly DartMatchService $darts) {}

    public function create(Request $request, string $store_slug): JsonResponse
    {
        $request->validate(['name' => ['nullable', 'string', 'max:100']]);

        return $this->run($request, $store_slug, fn ($store, $visitor, $member) => $this->darts->create($store, $visitor, $member, $request->input('name')), membersOnly: true);
    }

    public function join(Request $request, string $store_slug): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:4'],
            'name' => ['nullable', 'string', 'max:100'],
        ], ['code.*' => 'Oda kodu 4 haneli olmalı.']);

        return $this->run($request, $store_slug, fn ($store, $visitor, $member) => $this->darts->join($store, $visitor, $member, $data['code'], $data['name'] ?? null), membersOnly: true);
    }

    public function show(Request $request, string $store_slug, string $code): JsonResponse
    {
        $since = $request->query('since');

        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->show($store, $code, $visitor, is_numeric($since) ? (int) $since : null));
    }

    public function settings(Request $request, string $store_slug, string $code): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['sometimes', 'integer', 'in:301,501'],
            'double_out' => ['sometimes', 'boolean'],
        ]);

        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->updateSettings(
            $store, $code, $visitor, $data['mode'] ?? null, array_key_exists('double_out', $data) ? (bool) $data['double_out'] : null,
        ));
    }

    public function start(Request $request, string $store_slug, string $code): JsonResponse
    {
        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->start($store, $code, $visitor));
    }

    public function throwDart(Request $request, string $store_slug, string $code): JsonResponse
    {
        $data = $request->validate([
            'segment' => ['required', 'integer'],
            'multiplier' => ['required', 'integer', 'between:1,3'],
            'throw_count' => ['required', 'integer', 'min:0'],
        ]);

        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->throwDart(
            $store, $code, $visitor, (int) $data['segment'], (int) $data['multiplier'], (int) $data['throw_count'],
        ));
    }

    public function undo(Request $request, string $store_slug, string $code): JsonResponse
    {
        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->undo($store, $code, $visitor));
    }

    public function withdraw(Request $request, string $store_slug, string $code): JsonResponse
    {
        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->withdraw($store, $code, $visitor));
    }

    public function end(Request $request, string $store_slug, string $code): JsonResponse
    {
        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->end($store, $code, $visitor));
    }

    public function leave(Request $request, string $store_slug, string $code): JsonResponse
    {
        return $this->run($request, $store_slug, fn ($store, $visitor) => $this->darts->leave($store, $code, $visitor));
    }

    /** @param  Closure(Store, \App\Models\Visitor, ?\App\Models\Member): array<string, mixed>  $action */
    private function run(Request $request, string $store_slug, Closure $action, bool $membersOnly = false): JsonResponse
    {
        $store = Store::where('slug', $store_slug)->firstOrFail();
        abort_unless($store->show_darts, 404);

        [$visitor, $member] = $this->darts->actor($request);

        if (! $visitor) {
            return response()->json(['message' => 'Sayfayı yenileyip tekrar dene.'], 400);
        }

        // With membership on, taking a seat needs a member. EnsureMember already turned away anyone not logged in
        // or without a nickname; this catches what is left (a banned member, whom actor() treats as nobody).
        if ($membersOnly && ! $member && Membership::enabled($request)) {
            return response()->json(['message' => 'Şu an dart oynayamazsın.'], 403);
        }

        try {
            return response()->json($action($store, $visitor, $member));
        } catch (DartException $e) {
            return response()->json(['message' => $e->getMessage()] + $e->payload, $e->status);
        }
    }
}
