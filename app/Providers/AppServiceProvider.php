<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Passport would register /oauth/* on every request. The admin MCP OAuth routes are loaded
        // by routes/ai.php ONLY when MCP_ADMIN_ENABLED=true; with the flag off the site's routes stay unchanged.
        // (Must be called before Passport's provider boots.)
        \Laravel\Passport\Passport::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin MCP OAuth consent screen. Must live here, not in routes/ai.php: with `route:cache`
        // that file never runs and /oauth/authorize 500s ("AuthorizationViewResponse is not instantiable").
        if (config('mcp_admin.enabled')) {
            \Laravel\Passport\Passport::authorizationView('mcp.authorize');
        }

        // Anything the public menu is built from invalidates the cached menu when saved or deleted.
        foreach ([
            \App\Models\Product::class, \App\Models\StoreProduct::class, \App\Models\StoreProductPortion::class,
            \App\Models\Category::class, \App\Models\Store::class, \App\Models\Allergen::class, \App\Models\DietType::class,
            \App\Models\Campaign::class, \App\Models\CampaignItem::class, \App\Models\CampaignSchedule::class,
        ] as $model) {
            $model::saved(fn () => \App\Services\MenuCache::flush());
            $model::deleted(fn () => \App\Services\MenuCache::flush());
        }

        // Must live here, not in routes/web.php: with a cached route file
        // those definitions never run and the throttle middleware 500s.
        // Keyed by the visitor cookie, not the IP: everyone on the venue's
        // wifi shares one public IP and would otherwise share one quota.
        RateLimiter::for('guest-message', function (Request $request) {
            $slug = $request->route('store_slug');

            // A member is one real person on any number of devices: key on the account.
            // No per-IP ceiling then — the whole venue shares one wifi IP.
            if ($member = \App\Services\Members\MemberService::fromCookie($request)) {
                return Limit::perDay(2)->by("gm-member:{$member->id}:{$slug}")->response(function () {
                    return response()->json(['message' => 'Bugün için limitine ulaştın.'], 429);
                });
            }

            $visitor = $request->cookie('qr_menu_visitor_id') ?: $request->ip();

            return [
                Limit::perDay(2)->by("gm-visitor:{$visitor}:{$slug}")->response(function () {
                    return response()->json(['message' => 'Bugün için limitine ulaştın.'], 429);
                }),
                Limit::perHour(20)->by("gm-ip:{$request->ip()}:{$slug}")->response(function () {
                    return response()->json(['message' => 'Çok fazla istek geldi, biraz sonra tekrar dene.'], 429);
                }),
            ];
        });

        // Per visitor (a guest flipping thumbs), plus a generous per-IP cap:
        // the whole venue shares one wifi IP, so it must not throttle real guests.
        RateLimiter::for('song-vote', function (Request $request) {
            $slug = $request->route('store_slug');
            $visitor = $request->cookie('qr_menu_visitor_id') ?: $request->ip();

            return [
                Limit::perMinute(20)->by("sv-visitor:{$visitor}:{$slug}")->response(function () {
                    return response()->json(['message' => 'Çok hızlı oy veriyorsun.'], 429);
                }),
                Limit::perMinute(200)->by("sv-ip:{$request->ip()}:{$slug}")->response(function () {
                    return response()->json(['message' => 'Çok fazla istek geldi, biraz sonra tekrar dene.'], 429);
                }),
            ];
        });

        // Only brakes scripted token stuffing; a guest logs in once per device.
        // The IP ceiling is loose: a full venue logs in over one wifi IP.
        RateLimiter::for('member-login', function (Request $request) {
            $tooMany = fn () => response()->json(['message' => 'Çok fazla deneme, biraz sonra tekrar dene.'], 429);

            return [
                Limit::perMinute(10)->by('member-login:'.($request->cookie('qr_menu_visitor_id') ?: $request->ip()))->response($tooMany),
                Limit::perMinute(120)->by('member-login-ip:'.$request->ip())->response($tooMany),
            ];
        });

        // The nickname step checks availability as the guest types (debounced).
        RateLimiter::for('nickname', function (Request $request) {
            return Limit::perMinute(60)->by('nickname:'.($request->cookie('qr_menu_visitor_id') ?: $request->ip()));
        });

        // Dart scoreboard. Keyed by the visitor cookie, not the IP: the whole venue shares one wifi IP.
        // A 2s poll is ~30/min per phone, hence the roomy poll limit.
        $dartLimit = function (string $name, int $perMinute, int $decay = 1, ?string $message = null) {
            RateLimiter::for($name, function (Request $request) use ($name, $perMinute, $decay, $message) {
                $who = $request->cookie('qr_menu_visitor_id') ?: $request->ip();

                return Limit::perMinutes($decay, $perMinute)
                    ->by("{$name}:{$who}:{$request->route('store_slug')}")
                    ->response(fn () => response()->json(['message' => $message ?? 'Çok hızlı gidiyorsun, birkaç saniye sonra tekrar dene.'], 429));
            });
        };

        $dartLimit('dart-create', 5, 10, 'Çok fazla oda açtın, biraz sonra tekrar dene.');
        $dartLimit('dart-join', 20);
        $dartLimit('dart-throw', 90);
        $dartLimit('dart-poll', 120);

        RateLimiter::for('poll-vote', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip() . $request->route('store_slug'))->response(function () {
                return response()->json(['message' => 'Çok fazla oy kullandın.'], 429);
            });
        });
    }
}
