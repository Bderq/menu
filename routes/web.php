<?php

use App\Http\Controllers\MenuController;
use App\Http\Controllers\GuestMessageController;
use App\Http\Controllers\PollController;
use Illuminate\Support\Facades\Route;

// Must be registered before the /{store_slug} catch-all below, and stays outside
// TrackVisitor: reading the privacy notice must not itself open a visit.
Route::view('/gizlilik', 'privacy')->name('privacy');

Route::middleware([\App\Http\Middleware\TrackVisitor::class])->group(function () {
    // 10s polling — must not touch visitor/visit tracking on every tick
    Route::get('/api/{store_slug}/now-playing', [MenuController::class, 'nowPlaying'])
        ->withoutMiddleware(\App\Http\Middleware\TrackVisitor::class)
        ->name('api.now_playing');
    // Çerez onayı sayfa yenilenmeden: istemci qr_consent çerezini yazar ve buraya vurur;
    // işi TrackVisitor yapar (ziyareti kimlikli ziyaretçi adına açar), gövde boş.
    Route::post('/api/{store_slug}/consent', fn () => response()->noContent())
        ->middleware('throttle:30,1')
        ->name('api.consent');
    Route::post('/api/{store_slug}/message', [GuestMessageController::class, 'store'])
        ->middleware([\App\Http\Middleware\EnsureMember::class, 'throttle:guest-message']);
    Route::post('/api/{store_slug}/song-vote', [\App\Http\Controllers\SongVoteController::class, 'store'])
        ->middleware('throttle:song-vote')
        ->name('api.song_vote');
    
    // Google Review Interaction Funnel
    Route::prefix('api/{store_slug}/review-interaction')->group(function () {
        Route::post('/', [\App\Http\Controllers\GoogleReviewInteractionController::class, 'store']);
        Route::patch('/{id}', [\App\Http\Controllers\GoogleReviewInteractionController::class, 'update']);
        Route::post('/{id}/google-clicked', [\App\Http\Controllers\GoogleReviewInteractionController::class, 'googleClicked']);
    });

    Route::prefix('api/{store_slug}/polls')->group(function () {
        Route::get('/active', [PollController::class, 'active']);
        Route::get('/', [PollController::class, 'index']);
        Route::post('/{poll}/vote', [PollController::class, 'vote'])
            ->middleware([\App\Http\Middleware\EnsureMember::class, 'throttle:poll-vote']);
    });

    // Floyd's dart scoreboard: rooms, throws and a 2s poll. Every route 404s while stores.show_darts is off.
    // Poll and throws skip TrackVisitor (a poll must not open a visit every 2s): the device is read from the cookie.
    Route::prefix('api/{store_slug}/dart/matches')->controller(\App\Http\Controllers\DartMatchController::class)->group(function () {
        // Playing needs a member (like Ses Ver): EnsureMember answers 401/403 and the page opens the login flow.
        Route::post('/', 'create')->middleware([\App\Http\Middleware\EnsureDartsEnabled::class, \App\Http\Middleware\EnsureMember::class, 'throttle:dart-create'])->name('api.dart.create');
        Route::post('/join', 'join')->middleware([\App\Http\Middleware\EnsureDartsEnabled::class, \App\Http\Middleware\EnsureMember::class, 'throttle:dart-join'])->name('api.dart.join');
        Route::get('/{code}', 'show')->where('code', '[0-9]{4}')
            ->withoutMiddleware(\App\Http\Middleware\TrackVisitor::class)
            ->middleware('throttle:dart-poll')
            ->name('api.dart.show');
        Route::post('/{code}/throw', 'throwDart')->where('code', '[0-9]{4}')
            ->withoutMiddleware(\App\Http\Middleware\TrackVisitor::class)
            ->middleware('throttle:dart-throw')
            ->name('api.dart.throw');

        Route::middleware('throttle:dart-throw')->where(['code' => '[0-9]{4}'])->group(function () {
            Route::patch('/{code}/settings', 'settings')->name('api.dart.settings');
            Route::post('/{code}/start', 'start')->name('api.dart.start');
            Route::post('/{code}/undo', 'undo')->name('api.dart.undo');
            Route::post('/{code}/withdraw', 'withdraw')->name('api.dart.withdraw');
            Route::post('/{code}/end', 'end')->name('api.dart.end');
            Route::post('/{code}/leave', 'leave')->name('api.dart.leave');
        });
    });

    Route::prefix('api/member')->group(function () {
        Route::post('/google', [\App\Http\Controllers\MemberController::class, 'google'])
            ->middleware('throttle:member-login')
            ->name('api.member.google');
        Route::post('/logout', [\App\Http\Controllers\MemberController::class, 'logout'])->name('api.member.logout');
        Route::delete('/', [\App\Http\Controllers\MemberController::class, 'destroy'])->name('api.member.destroy');
        // Deliberately no {member} parameter: a profile can only be one's own.
        Route::get('/profile', [\App\Http\Controllers\MemberController::class, 'profile'])->name('api.member.profile');
        Route::get('/nickname/suggest', [\App\Http\Controllers\NicknameController::class, 'suggest'])
            ->middleware('throttle:nickname');
        Route::get('/nickname/check', [\App\Http\Controllers\NicknameController::class, 'check'])
            ->middleware('throttle:nickname');
        Route::post('/nickname', [\App\Http\Controllers\NicknameController::class, 'store'])
            ->middleware('throttle:nickname')
            ->name('api.member.nickname');
    });

    Route::get('/{store_slug}/dart', [\App\Http\Controllers\DartController::class, 'index'])
        ->middleware(\App\Http\Middleware\MembershipTestMode::class)
        ->name('dart.index');

    Route::get('/{store_slug}', [MenuController::class, 'index'])
        ->middleware(\App\Http\Middleware\MembershipTestMode::class)
        ->name('menu.index');

    Route::prefix('tracking')->group(function () {
        Route::post('/hit', [\App\Http\Controllers\TrackingController::class, 'hit']);
        Route::post('/fingerprint', [\App\Http\Controllers\TrackingController::class, 'fingerprint']);
        Route::post('/vote', [\App\Http\Controllers\TrackingController::class, 'toggleVote'])
            ->middleware(\App\Http\Middleware\EnsureMember::class);
    });
});

Route::get('/', function () {
    // Temporary redirect to gorukle for dev
    return redirect('/gorukle');
});

Route::post('/telegram/webhook', \App\Http\Controllers\TelegramWebhookController::class)->name('telegram.webhook');

Route::get('/store-tables/print', \App\Http\Controllers\StoreTablePrintController::class)
    ->middleware('auth')
    ->name('store-tables.print');

