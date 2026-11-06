<?php

namespace Tests\Feature\Darts;

use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Darts\Concerns\PlaysDarts;
use Tests\TestCase;

class DartProfileTest extends TestCase
{
    use PlaysDarts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDarts();
    }

    /** One finished 301 between two members; the host throws first. */
    private function match(Visitor $host, Visitor $other, bool $hostWins): void
    {
        $code = $this->createRoom($host)->json('match.code');
        $this->joinRoom($other, $code)->assertOk();
        $this->asDevice($host)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($host, $code, 'start')->assertOk();

        [$winner, $loser] = $hostWins ? [$host, $other] : [$other, $host];

        if ($hostWins) {
            foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
                $this->toss($host, $code, $s, $m)->assertOk();
            }
            foreach ([0, 0, 0] as $s) {
                $this->toss($other, $code, $s)->assertOk();
            }
        } else {
            foreach ([0, 0, 0] as $s) {
                $this->toss($host, $code, $s)->assertOk();
            }
            foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
                $this->toss($other, $code, $s, $m)->assertOk();
            }
            foreach ([0, 0, 0] as $s) {
                $this->toss($host, $code, $s)->assertOk();
            }
        }

        $this->toss($winner, $code, 20, 3)->assertOk();
        $this->toss($winner, $code, 19, 3)->assertOk();
        $this->toss($winner, $code, 2, 2)->assertOk()->assertJsonPath('match.status', 'finished');
    }

    public function test_profile_sums_counted_matches_and_builds_the_head_to_head_table(): void
    {
        $kaan = $this->member('kaan', 'Kaan37');
        $deniz = $this->member('deniz', 'Deniz');
        $mert = $this->member('mert', 'Mert');

        $this->match($kaan, $deniz, true);
        $this->match($kaan, $deniz, false);
        $this->match($kaan, $deniz, true);
        $this->match($kaan, $mert, false);

        $profile = $this->asDevice($kaan)->getJson('/api/member/profile')->assertOk();

        $profile->assertJsonPath('darts.matches', 4)
            ->assertJsonPath('darts.wins', 2)
            ->assertJsonPath('darts.best_checkout', 121)
            ->assertJsonPath('darts.c180', 2)
            ->assertJsonPath('darts.opponents', [
                ['opponent' => 'Deniz', 'won' => 2, 'lost' => 1],
                ['opponent' => 'Mert', 'won' => 0, 'lost' => 1],
            ]);
        // 602 points over 24 darts (two 301 checkouts in six darts each, two lost matches of six darts and no points).
        $this->assertSame(round((301 * 2) / (6 * 2 + 6 * 2) * 3, 1), $profile->json('darts.avg'));

        // The mirror image on the opponent's own profile.
        $this->asDevice($deniz)->getJson('/api/member/profile')
            ->assertJsonPath('darts.matches', 3)
            ->assertJsonPath('darts.wins', 1)
            ->assertJsonPath('darts.opponents', [['opponent' => 'Kaan37', 'won' => 1, 'lost' => 2]]);
    }

    public function test_a_member_with_no_counted_matches_has_an_empty_record(): void
    {
        $this->asDevice($this->member('a', 'Kaan37'))->getJson('/api/member/profile')
            ->assertJsonPath('darts.matches', 0)
            ->assertJsonPath('darts.avg', null)
            ->assertJsonPath('darts.opponents', []);
    }

    public function test_guest_matches_and_unfinished_matches_never_reach_the_profile(): void
    {
        $kaan = $this->member('kaan', 'Kaan37');
        $guest = $this->guest();
        $code = $this->createRoom($kaan)->json('match.code');
        $this->joinRoom($guest, $code, ['name' => 'Ali'])->assertOk();
        $this->act($kaan, $code, 'start')->assertOk();
        $this->toss($kaan, $code, 20, 3)->assertOk();
        $this->act($kaan, $code, 'end')->assertOk();

        $deniz = $this->member('deniz', 'Deniz');
        $code = $this->createRoom($kaan)->json('match.code');
        $this->joinRoom($deniz, $code)->assertOk();
        $this->act($kaan, $code, 'start')->assertOk();
        $this->act($deniz, $code, 'withdraw')->assertOk();

        $this->asDevice($kaan)->getJson('/api/member/profile')
            ->assertJsonPath('darts.matches', 0)
            ->assertJsonPath('darts.opponents', []);
    }

    public function test_three_player_matches_count_overall_but_not_in_the_head_to_head(): void
    {
        $kaan = $this->member('kaan', 'Kaan37');
        $deniz = $this->member('deniz', 'Deniz');
        $guest = $this->guest();
        $code = $this->createRoom($kaan)->json('match.code');
        $this->joinRoom($deniz, $code)->assertOk();
        $this->joinRoom($guest, $code, ['name' => 'Ali'])->assertOk();
        $this->asDevice($kaan)->patchJson($this->url("/{$code}/settings"), ['mode' => 301]);
        $this->act($kaan, $code, 'start')->assertOk();

        foreach ([[20, 3], [20, 3], [20, 3]] as [$s, $m]) {
            $this->toss($kaan, $code, $s, $m)->assertOk();
        }
        foreach ([$deniz, $guest] as $phone) {
            foreach ([0, 0, 0] as $s) {
                $this->toss($phone, $code, $s)->assertOk();
            }
        }
        $this->toss($kaan, $code, 20, 3)->assertOk();
        $this->toss($kaan, $code, 19, 3)->assertOk();
        $this->toss($kaan, $code, 2, 2)->assertOk();

        $this->asDevice($kaan)->getJson('/api/member/profile')
            ->assertJsonPath('darts.matches', 1)
            ->assertJsonPath('darts.wins', 1)
            ->assertJsonPath('darts.opponents', []);
    }

    public function test_a_deleted_opponent_shows_as_eski_uye(): void
    {
        $kaan = $this->member('kaan', 'Kaan37');
        $deniz = $this->member('deniz', 'Deniz');
        $this->match($kaan, $deniz, true);

        $this->asDevice($deniz)->deleteJson('/api/member')->assertOk();

        $this->asDevice($kaan)->getJson('/api/member/profile')
            ->assertJsonPath('darts.opponents', [['opponent' => 'Eski üye', 'won' => 1, 'lost' => 0]]);
    }

    public function test_the_record_is_only_ever_served_to_its_owner(): void
    {
        $kaan = $this->member('kaan', 'Kaan37');
        $deniz = $this->member('deniz', 'Deniz');
        $mert = $this->member('mert', 'Mert');
        $this->match($kaan, $deniz, true);

        // Mert played nothing; pointing the endpoint at someone else changes nothing.
        $this->asDevice($mert)->getJson('/api/member/profile?member_id='.$kaan->member_id)
            ->assertOk()
            ->assertJsonPath('nickname', 'Mert')
            ->assertJsonPath('darts.matches', 0);
        $this->asDevice($mert)->getJson('/api/member/profile/'.$kaan->member_id)->assertNotFound();
        $this->asDevice($mert)->getJson('/api/member/'.$kaan->member_id.'/darts')->assertNotFound();
    }
}
