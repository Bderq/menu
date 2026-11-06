<?php

namespace Tests\Feature\Darts;

use App\Models\DartMatch;
use App\Models\DartPlayer;
use App\Models\DartThrow;
use App\Models\Member;
use App\Models\ReservedNickname;
use App\Models\Store;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Darts\Concerns\PlaysDarts;
use Tests\TestCase;

class DartMatchTest extends TestCase
{
    use PlaysDarts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDarts();
    }

    public function test_every_route_is_a_404_while_the_flag_is_off(): void
    {
        $guest = $this->member('g', 'Kaan37');
        $code = $this->createRoom($guest)->assertOk()->json('match.code');

        Store::where('slug', 'floyd')->update(['show_darts' => false]);

        // Even a phone that is not logged in gets a plain 404, never a "log in" answer.
        $this->createRoom($this->guest())->assertNotFound();
        $this->joinRoom($this->guest(), $code)->assertNotFound();
        $this->createRoom($guest)->assertNotFound();
        $this->joinRoom($guest, $code)->assertNotFound();
        $this->show($guest, $code)->assertNotFound();
        $this->act($guest, $code, 'start')->assertNotFound();
        $this->act($guest, $code, 'throw', ['segment' => 1, 'multiplier' => 1, 'throw_count' => 0])->assertNotFound();
        $this->act($guest, $code, 'undo')->assertNotFound();
        $this->act($guest, $code, 'withdraw')->assertNotFound();
        $this->act($guest, $code, 'end')->assertNotFound();
        $this->act($guest, $code, 'leave')->assertNotFound();
        $this->asDevice($guest)->patchJson($this->url("/{$code}/settings"), ['mode' => 301])->assertNotFound();
        $this->asDevice($guest)->get('/floyd/dart')->assertNotFound();
    }

    public function test_the_flag_is_off_by_default_for_new_stores(): void
    {
        $store = Store::create(['slug' => 'yeni', 'name' => 'Yeni', 'theme_color' => '#000']);

        $this->assertFalse((bool) $store->fresh()->show_darts);
    }

    public function test_page_renders_with_resume_and_prefill_codes(): void
    {
        $host = $this->member('host', 'Kaan37');

        $this->asDevice($host)->get('/floyd/dart?oda=4821')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dart/Index')
                ->where('prefillCode', '4821')
                ->where('resumeCode', null)
                ->where('member.nickname', 'Kaan37')
                ->where('store.slug', 'floyd')
                ->missing('store.spotify_client_secret'));

        $code = $this->createRoom($host)->json('match.code');

        $this->asDevice($host)->get('/floyd/dart?oda=abc')
            ->assertInertia(fn ($page) => $page->where('resumeCode', $code)->where('prefillCode', null));
    }

    public function test_full_match_from_room_to_checkout(): void
    {
        $a = $this->member('a', 'Kaan37');
        $b = $this->member('b', 'Ali');

        $created = $this->createRoom($a)->assertOk();
        $code = $created->json('match.code');
        $this->assertMatchesRegularExpression('/^\d{4}$/', $code);
        $created->assertJsonPath('match.status', 'lobby')
            ->assertJsonPath('match.is_host', true)
            ->assertJsonPath('players.0.name', 'Kaan37')
            ->assertJsonPath('players.0.member', true);

        $joined = $this->joinRoom($b, $code)->assertOk()
            ->assertJsonPath('match.is_host', false)
            ->assertJsonPath('players.1.name', 'Ali')
            ->assertJsonPath('players.1.member', true);
        $this->assertCount(2, $joined->json('players'));

        $this->asDevice($a)->patchJson($this->url("/{$code}/settings"), ['mode' => 301, 'double_out' => true])
            ->assertOk()->assertJsonPath('match.mode', 301);
        $this->act($a, $code, 'start')->assertOk()->assertJsonPath('match.status', 'playing');
        $this->assertSame(2, DartMatch::first()->player_count);

        // A: 180, B: three misses, A: T20 T19 D2 (121 -> 61 -> 4 -> 0).
        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($a, $code, $s, $m)->assertOk();
        }
        $this->show($b, $code)->assertJsonPath('can_throw', true)->assertJsonPath('players.0.remaining', 121);
        foreach ([0, 0, 0] as $s) {
            $this->toss($b, $code, $s)->assertOk();
        }
        $this->toss($a, $code, 20, 3)->assertOk();
        $this->toss($a, $code, 19, 3)->assertOk();
        $final = $this->toss($a, $code, 2, 2)->assertOk();

        $final->assertJsonPath('match.status', 'finished')
            ->assertJsonPath('match.end_reason', 'checkout')
            ->assertJsonPath('winner_id', $final->json('players.0.id'))
            ->assertJsonPath('players.0.remaining', 0)
            ->assertJsonPath('players.0.result', 'won')
            ->assertJsonPath('players.1.result', 'lost')
            ->assertJsonPath('can_throw', false)
            ->assertJsonPath('players.0.max_checkout', 121)
            ->assertJsonPath('players.0.c180', 1);

        $this->assertSame(9, DartThrow::count());
        $this->assertContains('Kaan37 180 attı!', $final->json('events'));
        $this->assertStringContainsString('ile çıkış yaptı', $final->json('events.0'));
    }

    public function test_undo_by_thrower_or_host_only_and_replays_state(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $third = $this->guest(); // never sat down: no say at all
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->toss($host, $code, 20, 3)->assertOk();

        $this->show($other, $code)->assertJsonPath('can_undo', false);
        $this->show($host, $code)->assertJsonPath('can_undo', true);
        $this->act($other, $code, 'undo')->assertStatus(403);
        $this->act($third, $code, 'undo')->assertNotFound();

        $undone = $this->act($host, $code, 'undo')->assertOk();
        $undone->assertJsonPath('players.0.remaining', 241)
            ->assertJsonPath('turn.darts.0.segment', 20)
            ->assertJsonPath('throw_count', 1);
        $this->assertSame(1, DartThrow::count());

        // The turn moves on; whoever threw the last dart (or the host) may take it back.
        $this->toss($host, $code, 1)->assertOk();
        $this->toss($host, $code, 1)->assertOk();
        $this->toss($other, $code, 5)->assertOk();
        $this->show($other, $code)->assertJsonPath('can_undo', true);
        $this->show($host, $code)->assertJsonPath('can_undo', true); // host may undo anyone's last dart
        $this->act($host, $code, 'undo')->assertOk()->assertJsonPath('can_throw', false);
        $this->assertSame(3, DartThrow::count());
    }

    public function test_only_the_player_whose_turn_it_is_may_throw(): void
    {
        [$host, $other, $code] = $this->startedRoom();

        $count = $this->show($other, $code)->json('throw_count');
        $this->act($other, $code, 'throw', ['segment' => 20, 'multiplier' => 1, 'throw_count' => $count])
            ->assertStatus(409)
            ->assertJsonPath('can_throw', false)
            ->assertJsonPath('message', 'Sıra sende değil.');

        $this->assertSame(0, DartThrow::count());
    }

    public function test_stale_throw_count_gets_409_with_current_state_and_double_tap_adds_one_row(): void
    {
        [$host, , $code] = $this->startedRoom();

        $body = ['segment' => 20, 'multiplier' => 3, 'throw_count' => 0];

        $this->act($host, $code, 'throw', $body)->assertOk()->assertJsonPath('throw_count', 1);
        // The second tap carries the same (now outdated) count.
        $this->act($host, $code, 'throw', $body)
            ->assertStatus(409)
            ->assertJsonPath('throw_count', 1)
            ->assertJsonPath('players.0.remaining', 241);

        $this->assertSame(1, DartThrow::count());
    }

    public function test_the_same_turn_and_dart_cannot_be_stored_twice(): void
    {
        [$host, , $code] = $this->startedRoom();
        $this->toss($host, $code, 20)->assertOk();
        $row = DartThrow::first();

        $this->expectException(UniqueConstraintViolationException::class);

        DartThrow::create([
            'dart_match_id' => $row->dart_match_id, 'dart_player_id' => $row->dart_player_id,
            'turn_no' => $row->turn_no, 'dart_no' => $row->dart_no, 'segment' => 1, 'multiplier' => 1,
        ]);
    }

    public function test_invalid_throws_are_rejected(): void
    {
        [$host, , $code] = $this->startedRoom();

        foreach ([[25, 3], [21, 1], [0, 2], [-1, 1]] as [$s, $m]) {
            $this->act($host, $code, 'throw', ['segment' => $s, 'multiplier' => $m, 'throw_count' => 0])->assertStatus(422);
        }
        $this->act($host, $code, 'throw', ['segment' => 5, 'multiplier' => 4, 'throw_count' => 0])->assertStatus(422);

        $this->assertSame(0, DartThrow::count());
    }

    public function test_host_only_actions_and_stranger_devices(): void
    {
        $host = $this->member('host', 'Kaan37');
        $other = $this->member('other', 'Deniz');
        $stranger = $this->guest();
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($other, $code)->assertOk();

        $this->asDevice($other)->patchJson($this->url("/{$code}/settings"), ['mode' => 301])->assertStatus(403);
        $this->act($other, $code, 'start')->assertStatus(403);
        $this->act($other, $code, 'end')->assertStatus(403);

        $this->show($stranger, $code)->assertNotFound();
        $this->asDevice($stranger)->patchJson($this->url("/{$code}/settings"), ['mode' => 301])->assertNotFound();
        $this->act($stranger, $code, 'start')->assertNotFound();
        $this->act($stranger, $code, 'withdraw')->assertNotFound();

        $this->act($host, $code, 'start')->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301])->assertStatus(409);
        $this->act($host, $code, 'start')->assertStatus(409);
    }

    public function test_start_needs_two_players_and_settings_are_validated(): void
    {
        $host = $this->member('host', 'Kaan37');
        $code = $this->createRoom($host)->json('match.code');

        $this->act($host, $code, 'start')->assertStatus(422);
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 401])->assertStatus(422);
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['double_out' => false])
            ->assertOk()->assertJsonPath('match.double_out', false)->assertJsonPath('match.mode', 501);
    }

    public function test_joining_rules(): void
    {
        $host = $this->member('host', 'Kaan37');
        $code = $this->createRoom($host)->json('match.code');

        $this->joinRoom($this->member('x', 'Mehmet'), '0000')->assertStatus(404)->assertJsonPath('message', 'Bu kodda açık oda yok.');
        $this->joinRoom($this->member('y', 'Hakan'), 'abc')->assertStatus(422);

        // Same phone again returns to its seat instead of taking a second one.
        $ali = $this->member('ali', 'Ali');
        $first = $this->joinRoom($ali, $code)->assertOk();
        $again = $this->joinRoom($ali, $code)->assertOk();
        $this->assertSame($first->json('match.me'), $again->json('match.me'));
        $this->assertSame(2, DartPlayer::count());

        // One member cannot hold two seats from two phones.
        $memberA = $this->member('m', 'Deniz');
        $this->joinRoom($memberA, $code)->assertOk();
        $memberAnotherPhone = $this->device('floyd');
        $this->login($memberAnotherPhone, ['sub' => 'm']);
        $this->joinRoom($memberAnotherPhone, $code)->assertStatus(409);

        // Room fills up at four.
        $this->joinRoom($this->member('v', 'Veli'), $code)->assertOk();
        $this->joinRoom($this->member('t', 'Mert'), $code)->assertStatus(409)->assertJsonPath('message', 'Oda dolu (en fazla 4 oyuncu).');

        // Started: no more joiners (but seated phones reconnect).
        $this->act($host, $code, 'start')->assertOk();
        $this->joinRoom($this->member('g', 'Gec'), $code)->assertStatus(409)->assertJsonPath('message', 'Maç başlamış.');
        $this->joinRoom($ali, $code)->assertOk()->assertJsonPath('match.status', 'playing');
    }

    public function test_dart_needs_a_logged_in_member_with_a_nickname(): void
    {
        $host = $this->member('host', 'Kaan37');
        $code = $this->createRoom($host)->json('match.code');

        // A phone that never logged in: the login flow is asked for, nothing is created or joined.
        $this->createRoom($this->guest(), ['name' => 'Ali'])->assertStatus(401)->assertJsonPath('requires_member', true);
        $this->joinRoom($this->guest(), $code, ['name' => 'Ali'])->assertStatus(401)->assertJsonPath('requires_member', true);

        // Logged in but no nickname yet: the nickname step is asked for.
        $nameless = $this->device('floyd');
        $this->login($nameless, ['sub' => 'nn', 'email' => 'nn@example.com', 'name' => 'Ad Soyad']);
        $this->joinRoom($nameless, $code)->assertStatus(403)->assertJsonPath('requires_nickname', true);

        // A banned member is not let in either, and is not told why.
        $banned = $this->member('ban', 'Yasakli');
        Member::where('nickname', 'Yasakli')->update(['banned_at' => now()]);
        $this->joinRoom($banned, $code)->assertStatus(403)->assertJsonPath('message', 'Şu an dart oynayamazsın.');
        $this->createRoom($banned)->assertStatus(403);

        $this->assertSame(1, DartPlayer::count());
        $this->assertSame(1, DartMatch::count());
    }

    public function test_guest_names_are_tidied_and_cannot_pose_as_members_or_repeat(): void
    {
        // Only reachable with membership off (no login exists then); the names still must not pass for members.
        $this->member('known', 'Kaan37');
        $this->member('other', 'Deniz');
        config(['members.enforce' => false]);

        $host = $this->guest();
        $code = $this->createRoom($host, ['name' => 'Host'])->json('match.code');

        // HTML and control characters go; the rest is kept.
        $this->joinRoom($this->guest(), $code, ['name' => "  <b>Ali</b>\x07  Veli "])->assertOk()->assertJsonPath('players.1.name', 'Ali Veli');

        $this->joinRoom($this->guest(), $code, ['name' => 'ali veli'])->assertStatus(422)->assertJsonPath('message', 'Bu ad odada zaten var.');
        $this->joinRoom($this->guest(), $code, ['name' => 'KAAN37'])->assertStatus(422)->assertJsonPath('message', 'Bu ad bir üyeye ait, başka bir ad yaz.');
        $this->joinRoom($this->guest(), $code, ['name' => 'deniz'])->assertStatus(422)->assertJsonPath('message', 'Bu ad bir üyeye ait, başka bir ad yaz.');
        $this->joinRoom($this->guest(), $code, ['name' => 'A'])->assertStatus(422);
        $this->joinRoom($this->guest(), $code, ['name' => str_repeat('x', 21)])->assertStatus(422);
        $this->joinRoom($this->guest(), $code, ['name' => '1234'])->assertStatus(422);
        $this->joinRoom($this->guest(), $code, [])->assertStatus(422);
        $this->joinRoom($this->guest(), $code, ['name' => 'Floyd Personel'])->assertStatus(422);

        ReservedNickname::create(['nickname_key' => 'eskiuye', 'nickname' => 'EskiUye']);
        $this->joinRoom($this->guest(), $code, ['name' => 'EskiUye'])->assertStatus(422);

        $this->assertSame(2, DartPlayer::count());
    }

    public function test_turkish_dotted_capitals_collide_with_member_nicknames(): void
    {
        $this->member('host', 'istanbul');
        Member::first()->update(['nickname_key' => app(\App\Services\Members\NicknameService::class)->key('İstanbul')]);
        config(['members.enforce' => false]);

        $code = $this->createRoom($this->guest(), ['name' => 'Host'])->json('match.code');

        $this->joinRoom($this->guest(), $code, ['name' => 'İSTANBUL'])->assertStatus(422);
    }

    public function test_a_member_needs_no_name_and_a_sent_name_is_ignored(): void
    {
        $this->createRoom($this->member('m', 'Kaan37'), ['name' => 'Baska'])->assertOk()
            ->assertJsonPath('players.0.name', 'Kaan37')
            ->assertJsonPath('players.0.member', true);
    }

    public function test_membership_off_means_everyone_is_a_guest(): void
    {
        $member = $this->member('m', 'Kaan37');
        config(['members.enforce' => false]);

        // Rollback state: no login exists, so a name is asked for and nothing is ever recorded.
        $this->createRoom($member)->assertStatus(422);
        $this->createRoom($this->guest())->assertStatus(422);
        $this->createRoom($member, ['name' => 'Misafir'])->assertOk()->assertJsonPath('players.0.member', false);
    }

    public function test_one_open_room_per_phone_returns_the_resume_code(): void
    {
        $host = $this->member('host', 'Kaan37');
        $code = $this->createRoom($host)->json('match.code');

        $this->createRoom($host)->assertStatus(409)->assertJsonPath('resume_code', $code);
        $this->joinRoom($host, $code)->assertOk();
        $this->assertSame(1, DartMatch::count());

        $other = $this->member('o', 'Deniz');
        $second = $this->createRoom($other)->json('match.code');
        $this->joinRoom($other, $code)->assertStatus(409)->assertJsonPath('resume_code', $second);
    }

    public function test_room_codes_are_unique_among_open_rooms_only(): void
    {
        $store = Store::where('slug', 'floyd')->first();
        $make = fn (string $status) => DartMatch::create([
            'store_id' => $store->id, 'code' => '1234', 'status' => $status, 'last_activity_at' => now(),
        ]);

        $make(DartMatch::STATUS_LOBBY);
        $make(DartMatch::STATUS_FINISHED);
        $make(DartMatch::STATUS_CANCELLED);

        $this->expectException(UniqueConstraintViolationException::class);
        $make(DartMatch::STATUS_PLAYING);
    }

    public function test_host_leaving_the_lobby_cancels_it_and_a_guest_leaving_frees_the_seat(): void
    {
        $host = $this->member('host', 'Kaan37');
        $ali = $this->member('ali', 'Ali');
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($ali, $code)->assertOk();

        $this->act($ali, $code, 'leave')->assertOk()->assertJsonPath('left', true);
        $this->assertSame(1, DartPlayer::count());
        $this->show($ali, $code)->assertNotFound();
        $this->show($host, $code)->assertJsonCount(1, 'players');
        $this->joinRoom($ali, $code)->assertOk();

        $this->act($host, $code, 'leave')->assertOk()->assertJsonPath('match.status', 'cancelled');
        $this->show($ali, $code)->assertOk()->assertJsonPath('match.status', 'cancelled');
        $this->joinRoom($this->member('g', 'Gec'), $code)->assertStatus(404);
        // The code is free for a new room again.
        $this->createRoom($host)->assertOk();
    }

    public function test_leave_is_refused_once_the_match_started(): void
    {
        [$host, $other, $code] = $this->startedRoom();

        $this->act($other, $code, 'leave')->assertStatus(409);
        $this->assertSame(2, DartPlayer::count());
    }

    public function test_withdrawing_keeps_a_three_player_match_going_and_skips_the_seat(): void
    {
        $host = $this->member('host', 'Kaan37');
        $b = $this->member('b', 'Deniz');
        $c = $this->member('c', 'Ali');
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($b, $code)->assertOk();
        $this->joinRoom($c, $code)->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();

        foreach ([20, 20, 20] as $s) {
            $this->toss($host, $code, $s)->assertOk();
        }

        // B (up next) withdraws: C is up.
        $this->act($b, $code, 'withdraw')->assertOk()->assertJsonPath('players.1.left', true);
        $this->show($c, $code)->assertJsonPath('can_throw', true)->assertJsonPath('match.status', 'playing');
        $this->show($b, $code)->assertJsonPath('can_throw', false);

        foreach ([1, 1, 1] as $s) {
            $this->toss($c, $code, $s)->assertOk();
        }
        // Wraps back past the withdrawn seat.
        $this->show($host, $code)->assertJsonPath('can_throw', true);

        // Down to one: the match is unfinished.
        $this->act($host, $code, 'withdraw')->assertOk()
            ->assertJsonPath('match.status', 'abandoned')
            ->assertJsonPath('match.end_reason', 'all_left');
    }

    public function test_withdrawing_mid_turn_in_a_two_player_match_abandons_it(): void
    {
        [$host, $other, $code] = $this->startedRoom();

        $this->act($other, $code, 'withdraw')->assertOk()->assertJsonPath('match.status', 'abandoned');
        $this->assertFalse((bool) DartMatch::first()->counts_for_stats);
    }

    public function test_host_ending_a_running_match_makes_it_unfinished(): void
    {
        [$host, $other, $code] = $this->startedRoom();

        $this->act($other, $code, 'end')->assertStatus(403);
        $this->act($host, $code, 'end')->assertOk()
            ->assertJsonPath('match.status', 'abandoned')
            ->assertJsonPath('match.end_reason', 'host_ended');
        $this->toss($host, $code, 20)->assertStatus(409);
    }

    public function test_poll_returns_changed_false_until_something_happens(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $version = $this->show($other, $code)->json('version');

        $this->show($other, $code, $version)->assertOk()->assertExactJson(['changed' => false, 'version' => $version]);

        $this->toss($host, $code, 20)->assertOk();

        $this->show($other, $code, $version)->assertJsonPath('changed', true)->assertJsonPath('version', $version + 1);
    }

    public function test_stale_rooms_are_closed_lazily_on_read_and_write(): void
    {
        $host = $this->member('host', 'Kaan37');
        $code = $this->createRoom($host)->json('match.code');

        DartMatch::query()->update(['last_activity_at' => now()->subMinutes(29)]);
        $this->show($host, $code)->assertJsonPath('match.status', 'lobby');

        DartMatch::query()->update(['last_activity_at' => now()->subMinutes(31)]);
        $this->show($host, $code)->assertJsonPath('match.status', 'cancelled')->assertJsonPath('match.end_reason', 'stale');

        [$a, $b, $code2] = $this->startedRoom($this->member('x', 'Xx1'), $this->member('y', 'Yy2'));
        DartMatch::where('code', $code2)->update(['last_activity_at' => now()->subMinutes(59)]);
        $this->toss($a, $code2, 20)->assertOk();

        DartMatch::where('code', $code2)->update(['last_activity_at' => now()->subMinutes(61)]);
        $this->toss($a, $code2, 20)->assertStatus(409)
            ->assertJsonPath('match.status', 'abandoned')
            ->assertJsonPath('match.end_reason', 'stale');
        $this->assertSame(1, DartThrow::count(), 'the late throw was not stored');
    }

    public function test_state_never_leaks_personal_data(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->toss($host, $code, 20)->assertOk();

        foreach ([$host, $other] as $phone) {
            $json = $this->show($phone, $code)->getContent();

            foreach ([$host->uuid, $other->uuid, 'example.com', 'Gerçek Ad', 'google', 'visitor', 'email', 'sub'] as $secret) {
                $this->assertStringNotContainsString($secret, $json, "leaked: {$secret}");
            }
        }
    }

    public function test_rate_limits_are_per_visitor_and_answer_in_turkish(): void
    {
        $member = $this->member('r', 'Hakan');
        for ($i = 0; $i < 20; $i++) {
            $this->joinRoom($member, '0000')->assertStatus(404);
        }
        $this->joinRoom($member, '0000')->assertStatus(429)->assertJsonStructure(['message']);

        // Another phone on the same wifi IP is not affected.
        $this->joinRoom($this->member('r2', 'Mehmet'), '0000')->assertStatus(404);

        $host = $this->member('h', 'Kaan37');
        for ($i = 0; $i < 5; $i++) {
            $this->createRoom($host);
        }
        $this->createRoom($host)->assertStatus(429)->assertJsonPath('message', 'Çok fazla oda açtın, biraz sonra tekrar dene.');
    }

    public function test_a_request_without_a_device_cookie_is_refused(): void
    {
        // Creating needs a logged-in member: no cookie, no member.
        $this->postJson($this->url(), ['name' => 'Ali'])->assertStatus(401);
        // The poll skips TrackVisitor and reads the cookie only.
        $this->getJson($this->url('/1234'))->assertStatus(400);
    }

    public function test_admin_can_switch_the_flag_on_from_the_store_form(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $store = Store::where('slug', 'floyd')->first();
        $store->update(['show_darts' => false]);

        \Livewire\Livewire::test(\App\Filament\Resources\Stores\Pages\EditStore::class, ['record' => $store->getKey()])
            ->fillForm(['show_darts' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue((bool) $store->fresh()->show_darts);
    }
}
