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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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

        RateLimiter::for('poll-vote', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip() . $request->route('store_slug'))->response(function () {
                return response()->json(['message' => 'Çok fazla oy kullandın.'], 429);
            });
        });
    }
}
