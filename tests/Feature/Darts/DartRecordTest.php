<?php

namespace Tests\Feature\Darts;

use App\Models\DartMatch;
use App\Models\DartPlayer;
use App\Models\DartThrow;
use App\Models\Member;
use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Darts\Concerns\PlaysDarts;
use Tests\TestCase;

class DartRecordTest extends TestCase
{
    use PlaysDarts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDarts();
    }

    /** Host checks out 301 in nine darts: 180, (other misses three), then T20 T19 D2. */
    private function playToCheckout(Visitor $host, Visitor $other, string $code): void
    {
        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($host, $code, $s, $m)->assertOk();
        }
        foreach ([0, 0, 0] as $s) {
            $this->toss($other, $code, $s)->assertOk();
        }
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->toss($host, $code, 19, 3)->assertOk();
        $this->toss($host, $code, 2, 2)->assertOk()->assertJsonPath('match.status', 'finished');
    }

    public function test_a_finished_match_of_two_members_is_counted_and_snapshots_the_numbers(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->playToCheckout($host, $other, $code);

        $match = DartMatch::first();
        $this->assertSame('finished', $match->status);
        $this->assertSame('checkout', $match->end_reason);
        $this->assertTrue($match->counts_for_stats);
        $this->assertNotNull($match->finished_at);

        $winner = DartPlayer::where('visitor_id', $host->id)->first();
        $this->assertSame($winner->id, $match->winner_player_id);
        $this->assertSame('won', $winner->result);
        $this->assertSame(6, $winner->darts_thrown);
        $this->assertSame(301, $winner->points_scored);
        $this->assertSame(1, $winner->doubles);
        $this->assertSame(5, $winner->triples);
        $this->assertSame(0, $winner->misses);
        $this->assertSame(1, $winner->c180);
        $this->assertSame(2, $winner->tons, '180 and the 121 checkout turn are both 100+');
        $this->assertSame(180, $winner->max_turn);
        $this->assertSame(121, $winner->max_checkout);

        $loser = DartPlayer::where('visitor_id', $other->id)->first();
        $this->assertSame('lost', $loser->result);
        $this->assertSame(3, $loser->darts_thrown);
        $this->assertSame(3, $loser->misses);
        $this->assertSame(0, $loser->points_scored);

        $this->show($other, $code)->assertJsonPath('match.counted', true);
    }

    public function test_a_guest_in_the_match_means_it_is_not_counted(): void
    {
        $host = $this->member('host', 'Kaan37');
        $guest = $this->guest();
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($guest, $code, ['name' => 'Ali'])->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();
        $this->playToCheckout($host, $guest, $code);

        $this->assertFalse(DartMatch::first()->counts_for_stats);
        $this->assertSame('finished', DartMatch::first()->status);
        $this->show($guest, $code)->assertJsonPath('match.counted', false);
    }

    public function test_two_guests_are_not_counted(): void
    {
        $a = $this->guest();
        $b = $this->guest();
        $code = $this->createRoom($a, ['name' => 'Ali'])->json('match.code');
        $this->joinRoom($b, $code, ['name' => 'Veli'])->assertOk();
        $this->asDevice($a)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($a, $code, 'start')->assertOk();
        $this->playToCheckout($a, $b, $code);

        $this->assertFalse(DartMatch::first()->counts_for_stats);
    }

    public function test_one_member_among_guests_is_not_counted(): void
    {
        $host = $this->member('host', 'Kaan37');
        $guest = $this->guest();
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($guest, $code, ['name' => 'Ali'])->assertOk();
        $other = $this->guest();
        $this->joinRoom($other, $code, ['name' => 'Veli'])->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();
        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($host, $code, $s, $m)->assertOk();
        }
        foreach ([$guest, $other] as $phone) {
            foreach ([0, 0, 0] as $s) {
                $this->toss($phone, $code, $s)->assertOk();
            }
        }
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->toss($host, $code, 19, 3)->assertOk();
        $this->toss($host, $code, 2, 2)->assertOk()->assertJsonPath('match.status', 'finished');

        $this->assertFalse(DartMatch::first()->counts_for_stats);
    }

    public function test_a_three_player_match_with_two_members_counts_but_is_not_a_two_player_record(): void
    {
        $host = $this->member('host', 'Kaan37');
        $b = $this->member('b', 'Deniz');
        $c = $this->guest();
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($b, $code)->assertOk();
        $this->joinRoom($c, $code, ['name' => 'Ali'])->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();

        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($host, $code, $s, $m)->assertOk();
        }
        foreach ([$b, $c] as $phone) {
            foreach ([0, 0, 0] as $s) {
                $this->toss($phone, $code, $s)->assertOk();
            }
        }
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->toss($host, $code, 19, 3)->assertOk();
        $this->toss($host, $code, 2, 2)->assertOk()->assertJsonPath('match.status', 'finished');

        $match = DartMatch::first();
        $this->assertTrue($match->counts_for_stats);
        $this->assertSame(3, $match->player_count);
    }

    public function test_a_withdrawn_player_is_marked_when_the_match_still_finishes(): void
    {
        $host = $this->member('host', 'Kaan37');
        $b = $this->member('b', 'Deniz');
        $c = $this->guest();
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($b, $code)->assertOk();
        $this->joinRoom($c, $code, ['name' => 'Ali'])->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();

        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($host, $code, $s, $m)->assertOk();
        }
        $this->act($b, $code, 'withdraw')->assertOk();
        foreach ([0, 0, 0] as $s) {
            $this->toss($c, $code, $s)->assertOk();
        }
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->toss($host, $code, 19, 3)->assertOk();
        $this->toss($host, $code, 2, 2)->assertOk()->assertJsonPath('match.status', 'finished');

        $this->assertSame('withdrew', DartPlayer::where('visitor_id', $b->id)->value('result'));
        $this->assertSame('lost', DartPlayer::where('visitor_id', $c->id)->value('result'));
        $this->assertTrue(DartMatch::first()->counts_for_stats, 'two members were in it, one of them withdrew');
    }

    public function test_unfinished_matches_write_nothing_to_anyones_record(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->toss($host, $code, 20, 3)->assertOk();
        $this->act($host, $code, 'end')->assertOk();

        $match = DartMatch::first();
        $this->assertSame('abandoned', $match->status);
        $this->assertFalse($match->counts_for_stats);
        $this->assertNull($match->winner_player_id);
        $this->assertSame(0, DartPlayer::whereNotNull('result')->count());
        $this->assertSame(0, (int) DartPlayer::sum('darts_thrown'));
        $this->assertSame(0, (int) DartPlayer::sum('points_scored'));
    }

    public function test_a_finished_match_takes_no_more_throws_or_undo(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->playToCheckout($host, $other, $code);

        $this->toss($other, $code, 20)->assertStatus(409);
        $this->act($host, $code, 'undo')->assertStatus(409);
        $this->assertSame(9, DartThrow::count());
    }

    public function test_finished_codes_can_be_reused_and_reconnect_shows_the_result(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->playToCheckout($host, $other, $code);

        $this->show($other, $code)->assertOk()->assertJsonPath('match.status', 'finished')->assertJsonPath('players.1.result', 'lost');
        $this->assertNull(app(\App\Services\Darts\DartMatchService::class)->resumeCode(Store::first(), $host->fresh()));
        // The code is free again and a brand-new room works.
        $this->createRoom($host)->assertOk();
    }

    public function test_close_stale_command_closes_idle_rooms_only(): void
    {
        $store = Store::first();
        $make = fn (string $status, int $idleMinutes) => DartMatch::create([
            'store_id' => $store->id, 'code' => (string) random_int(1000, 9999), 'status' => $status,
            'last_activity_at' => now()->subMinutes($idleMinutes), 'version' => 1,
        ]);

        $oldLobby = $make('lobby', 31);
        $freshLobby = $make('lobby', 29);
        $oldPlaying = $make('playing', 61);
        $freshPlaying = $make('playing', 59);
        $finished = $make('finished', 500);

        $this->artisan('darts:close-stale')->assertSuccessful();

        $this->assertSame('cancelled', $oldLobby->fresh()->status);
        $this->assertSame('stale', $oldLobby->fresh()->end_reason);
        $this->assertSame(2, $oldLobby->fresh()->version);
        $this->assertSame('lobby', $freshLobby->fresh()->status);
        $this->assertSame('abandoned', $oldPlaying->fresh()->status);
        $this->assertSame('playing', $freshPlaying->fresh()->status);
        $this->assertSame('finished', $finished->fresh()->status);
    }

    public function test_prune_deletes_old_uncounted_matches_and_their_throws_but_keeps_the_rest(): void
    {
        $store = Store::first();
        $make = function (string $status, bool $counts, int $ageDays) use ($store) {
            $match = DartMatch::create([
                'store_id' => $store->id, 'code' => (string) random_int(1000, 9999), 'status' => $status,
                'counts_for_stats' => $counts, 'last_activity_at' => now(), 'version' => 1,
            ]);
            $player = DartPlayer::create(['dart_match_id' => $match->id, 'name' => 'Ali', 'seat_order' => 0]);
            DartThrow::create(['dart_match_id' => $match->id, 'dart_player_id' => $player->id, 'turn_no' => 1, 'dart_no' => 1, 'segment' => 20, 'multiplier' => 1]);
            DartMatch::whereKey($match->id)->update(['updated_at' => now()->subDays($ageDays)]);

            return $match->id;
        };

        $gone = [$make('cancelled', false, 31), $make('abandoned', false, 45), $make('finished', false, 31)];
        $kept = [
            $make('finished', true, 400),      // counted: stays
            $make('cancelled', false, 29),     // too recent
            $make('lobby', false, 100),        // open rooms are close-stale's business
            $make('playing', false, 100),
        ];

        $this->artisan('darts:prune --dry-run')->expectsOutputToContain('dart matches: 3')->assertSuccessful();
        $this->assertSame(7, DartMatch::count());

        $this->artisan('darts:prune')->assertSuccessful();

        $this->assertSame([], DartMatch::whereIn('id', $gone)->pluck('id')->all());
        $this->assertSame(4, DartMatch::whereIn('id', $kept)->count());
        $this->assertSame(4, DartThrow::count(), 'throws of deleted matches went with them');
        $this->assertSame(4, DartPlayer::count());
    }

    public function test_deleting_the_account_renames_the_seats_to_eski_uye(): void
    {
        [$host, $other, $code] = $this->startedRoom();
        $this->playToCheckout($host, $other, $code);
        $memberId = $host->fresh()->member_id;

        $this->asDevice($host)->deleteJson('/api/member')->assertOk();

        $this->assertNull(Member::find($memberId));
        $seat = DartPlayer::where('visitor_id', $host->id)->first();
        $this->assertSame('Eski üye', $seat->name);
        $this->assertNull($seat->member_id);
        $this->assertSame('Deniz', DartPlayer::where('visitor_id', $other->id)->value('name'), 'the other member is untouched');
        $this->assertSame(9, DartThrow::count(), 'the match record itself stays');

        $this->show($other, $code)->assertJsonPath('players.0.name', 'Eski üye');
    }

    public function test_deleting_a_member_row_any_other_way_does_it_too(): void
    {
        [$host, $other, $code] = $this->startedRoom();

        Member::findOrFail($host->fresh()->member_id)->delete();

        $this->assertSame('Eski üye', DartPlayer::where('visitor_id', $host->id)->value('name'));
    }
}
