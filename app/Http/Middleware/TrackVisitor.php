<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\StoreTable;
use App\Models\Visit;
use App\Models\Visitor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitor
{
    public const COOKIE = 'qr_menu_visitor_id';

    /** Set client-side ("1") once the guest accepts analytics. Absent = anonymous counting only. */
    public const CONSENT_COOKIE = 'qr_consent';

    /** Request attribute holding this device's functional Visitor (its member = who is logged in). */
    public const VISITOR_ATTRIBUTE = 'tracking_visitor';

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isUntrackedPath($request) || $this->isBot($request)) {
            return $next($request);
        }

        $storeId = null;
        if ($slug = $request->route('store_slug')) {
            $storeId = $this->resolveStoreId($slug);

            // Unknown slug (scanners hitting /.env, /wp-login.php, …): never open a record.
            if (! $storeId) {
                return $next($request);
            }
        }

        $consented = $request->cookie(self::CONSENT_COOKIE) === '1';

        // The cookie visitor is the *functional* identity (likes, poll votes,
        // message limits). Analytics attach to it only with consent; without,
        // visits hang off a per-day anonymous visitor (see anonymousVisitor()).
        $uuid = $request->cookie(self::COOKIE);
        $visitor = $uuid ? Visitor::where('uuid', $uuid)->where('is_anonymous', false)->first() : null;

        // A tracking call from an unknown device without a menu page load has nothing to attach to.
        if (! $visitor && ! $storeId) {
            return $next($request);
        }

        if (! $visitor) {
            $uuid = (string) Str::uuid();
            $visitor = Visitor::create([
                'uuid' => $uuid,
                'ip_address' => $consented ? $request->ip() : null,
                'user_agent' => $consented ? $request->userAgent() : null,
                'last_seen_at' => now(),
            ]);
        } else {
            $visitor->update(['last_seen_at' => now()]);
        }

        $tableId = null;
        if ($storeId && $request->query('masa')) {
            $tableId = StoreTable::where('store_id', $storeId)
                ->where('qr_token', $request->query('masa'))
                ->value('id');
        }

        $analyticsVisitor = $consented ? $visitor : $this->anonymousVisitor($request);

        // Live session: most recent visit within the inactivity window
        // (for the same store when the route names one).
        $visit = Visit::where('visitor_id', $analyticsVisitor->id)
            ->where('started_at', '>', now()->subMinutes((int) config('analytics.session_minutes', 30)))
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->latest('started_at')
            ->first();

        // Every fresh QR scan (?masa=) re-attributes the live session to that
        // table, even if it already had one — someone who scans A3, then
        // physically moves and scans A8 within the same session window, is
        // now at A8. Only a real menu-page load carries ?masa=; the SPA's own
        // XHRs (tracking hits, guest messages) never do, so this can't get
        // overwritten mid-session by anything other than an actual new scan.
        if ($visit && $tableId && $visit->table_id !== $tableId) {
            $visit->update(['table_id' => $tableId]);
        }

        // Only a menu page load (store known) may open a new visit. A tracking hit
        // arriving after the window closed is dropped instead of creating a store-less visit.
        if (! $visit && $storeId) {
            $visit = Visit::create([
                'visitor_id' => $analyticsVisitor->id,
                'store_id' => $storeId,
                'table_id' => $tableId,
                'referer_host' => $this->externalRefererHost($request),
                'utm_source' => $request->query('utm_source'),
                'started_at' => now(),
                'ip_address' => $consented ? $request->ip() : null,
                'user_agent' => $consented ? $request->userAgent() : null,
            ]);
        }

        $request->merge([
            'tracking_visitor_id' => $visitor->id,
            'tracking_visit_id' => $visit?->id,
            'tracking_uuid' => $uuid,
        ]);

        // Request attribute, not input: a client can't smuggle it in through the body.
        $request->attributes->set(self::VISITOR_ATTRIBUTE, $visitor);

        $response = $next($request);

        if ($request->cookie(self::COOKIE) !== $uuid) {
            $response->headers->setCookie(cookie()->forever(self::COOKIE, $uuid));
        }

        return $response;
    }

    /**
     * Identity for guests who have not consented to analytics: a uuid derived
     * from a salted daily hash of IP + user agent. Nothing identifying is
     * stored on the row and tomorrow the same guest hashes to someone else,
     * so it can count a day's traffic but never recognise a returning guest.
     */
    protected function anonymousVisitor(Request $request): Visitor
    {
        $hash = hash_hmac(
            'sha256',
            $request->ip().'|'.$request->userAgent().'|'.now()->format('Y-m-d'),
            (string) config('app.key'),
        );

        $visitor = Visitor::createOrFirst(
            ['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, $hash)->toString()],
            ['is_anonymous' => true, 'last_seen_at' => now()],
        );

        if (! $visitor->wasRecentlyCreated) {
            $visitor->update(['last_seen_at' => now()]);
        }

        return $visitor;
    }

    protected function isUntrackedPath(Request $request): bool
    {
        return $request->is('_debugbar*', 'telescope*', 'horizon*', 'admin*', 'storage/*')
            || preg_match('/\.(ico|png|jpg|jpeg|gif|svg|webp|css|js|woff|woff2|ttf|map|txt|xml|php|env)$/i', $request->path());
    }

    protected function isBot(Request $request): bool
    {
        $userAgent = trim((string) $request->userAgent());

        if ($userAgent === '') {
            return true;
        }

        foreach ((array) config('analytics.bot_user_agents', []) as $fragment) {
            if (stripos($userAgent, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function resolveStoreId(string $slug): ?int
    {
        $id = Cache::remember(
            'analytics:store_id_by_slug:'.$slug,
            now()->addMinutes(5),
            fn () => Store::where('slug', $slug)->value('id') ?? 0,
        );

        return $id ?: null;
    }

    protected function externalRefererHost(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        $host = $referer ? parse_url($referer, PHP_URL_HOST) : null;

        // Same-site referer (reload / tab switch) is not a source.
        return ($host && $host !== $request->getHost()) ? $host : null;
    }
}
