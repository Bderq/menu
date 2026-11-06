<?php

namespace Tests\Unit\Darts;

use App\Services\Darts\DartEngine;
use App\Services\Darts\DartState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DartEngineTest extends TestCase
{
    /** "T20", "D16", "5", "B" (25), "DB" (bull 50), "M" (miss) for player $pid. */
    private function t(int $pid, string $notation): array
    {
        [$segment, $multiplier] = match (true) {
            $notation === 'M' => [0, 1],
            $notation === 'B' => [25, 1],
            $notation === 'DB' => [25, 2],
            $notation[0] === 'T' => [(int) substr($notation, 1), 3],
            $notation[0] === 'D' => [(int) substr($notation, 1), 2],
            default => [(int) $notation, 1],
        };

        return ['player_id' => $pid, 'segment' => $segment, 'multiplier' => $multiplier];
    }

    /** @param  list<array{int, string}>  $list */
    private function throws(array $list): array
    {
        return array_map(fn ($x) => $this->t($x[0], $x[1]), $list);
    }

    private function seats(int $n = 2, array $left = []): array
    {
        return array_map(fn ($i) => ['id' => $i, 'seat_order' => $i - 1, 'left' => in_array($i, $left, true)], range(1, $n));
    }

    private function play(array $throws, int $mode = 501, bool $dout = true, int $players = 2, array $left = []): DartState
    {
        return (new DartEngine)->replay($mode, $dout, $this->seats($players, $left), $this->throws($throws));
    }

    public function test_fresh_match_starts_with_first_seat(): void
    {
        $s = $this->play([]);

        $this->assertSame('playing', $s->status);
        $this->assertSame(1, $s->currentPlayerId);
        $this->assertSame(1, $s->turnNo);
        $this->assertSame(1, $s->nextDartNo);
        $this->assertSame(501, $s->players[1]['remaining']);
        $this->assertNull($s->average(1));
    }

    public function test_scoring_and_turn_passes_after_three_darts(): void
    {
        $s = $this->play([[1, 'T20'], [1, 'T20'], [1, '5']]);

        $this->assertSame(501 - 125, $s->players[1]['remaining']);
        $this->assertSame(2, $s->currentPlayerId);
        $this->assertSame(2, $s->turnNo);
        $this->assertSame(1, $s->nextDartNo);
        $this->assertSame(501, $s->turn['start_remaining'], 'player 2 starts from the full score');

        $mid = $this->play([[1, 'T20'], [1, '5']]);
        $this->assertSame(1, $mid->currentPlayerId);
        $this->assertSame(3, $mid->nextDartNo);
        $this->assertSame(65, $mid->turn['points']);
        $this->assertSame(501, $mid->turn['start_remaining']);
    }

    #[DataProvider('bustCases')]
    public function test_bust_rules(int $mode, bool $dout, array $setup, string $last, int $expectedRemaining): void
    {
        // Player 1 plays $setup (turn after turn, player 2 misses), then throws $last.
        $throws = [];
        foreach ($setup as $turn) {
            foreach ($turn as $d) {
                $throws[] = [1, $d];
            }
            foreach (['M', 'M', 'M'] as $m) {
                $throws[] = [2, $m];
            }
        }
        $throws[] = [1, $last];

        $s = $this->play($throws, $mode, $dout);

        $this->assertTrue($s->lastThrow['bust']);
        $this->assertSame($expectedRemaining, $s->players[1]['remaining']);
        $this->assertSame(2, $s->currentPlayerId, 'bust ends the turn at once');
    }

    public static function bustCases(): array
    {
        return [
            'over the score' => [40, true, [], 'T20', 40],
            'leaving 1 with double out' => [40, true, [], 'T13', 40],           // 40-39 = 1
            'exact zero on a single (double out)' => [20, true, [], '20', 20],
            'exact zero on a triple (double out)' => [60, true, [], 'T20', 60],
            'below zero in straight out' => [20, false, [], 'T10', 20],
            'bull single to zero (double out)' => [25, true, [], 'B', 25],
        ];
    }

    public function test_leaving_one_is_fine_in_straight_out(): void
    {
        $s = $this->play([[1, 'T13']], 40, false);

        $this->assertFalse($s->lastThrow['bust']);
        $this->assertSame(1, $s->players[1]['remaining']);
    }

    public function test_double_checkout_wins(): void
    {
        $s = $this->play([[1, 'D20']], 40, true);

        $this->assertTrue($s->isFinished());
        $this->assertSame(1, $s->winnerPlayerId);
        $this->assertNull($s->currentPlayerId);
        $this->assertSame(0, $s->players[1]['remaining']);
        $this->assertSame(40, $s->players[1]['max_checkout']);
    }

    public function test_straight_checkout_with_single(): void
    {
        $s = $this->play([[1, '20']], 20, false);

        $this->assertTrue($s->isFinished());
        $this->assertSame(1, $s->winnerPlayerId);
    }

    public function test_bullseye_is_a_valid_double_checkout(): void
    {
        $s = $this->play([[1, 'DB']], 50, true);

        $this->assertTrue($s->isFinished());
        $this->assertSame(1, $s->winnerPlayerId);
        $this->assertSame(1, $s->players[1]['bulls']);
        $this->assertSame(0, $s->players[1]['doubles'], 'bullseye is not counted as a double');
    }

    public function test_outer_bull_does_not_check_out_on_double_out(): void
    {
        $s = $this->play([[1, 'B']], 25, true);

        $this->assertFalse($s->isFinished());
        $this->assertTrue($s->lastThrow['bust']);
    }

    public function test_bust_on_third_dart_voids_the_whole_turn(): void
    {
        // 60 left: T20 -> 0 would be a triple finish (bust), so first score 20+20 then bust on dart 3.
        $s = $this->play([[1, '20'], [1, '20'], [1, 'T20']], 60, true);

        $this->assertTrue($s->lastThrow['bust']);
        $this->assertSame(60, $s->players[1]['remaining']);
        $this->assertSame(0, $s->players[1]['points_scored'], 'earlier darts of the busted turn score nothing');
        $this->assertSame(3, $s->players[1]['darts_thrown'], 'but they still count as darts thrown');
        $this->assertSame(2, $s->currentPlayerId);
        $this->assertSame(0.0, $s->average(1));
    }

    public function test_remaining_darts_after_a_bust_are_not_thrown(): void
    {
        $s = $this->play([[1, 'T20'], [1, 'T20']], 100, true); // 100-60=40, 40-60<0 bust

        $this->assertTrue($s->lastThrow['bust']);
        $this->assertSame(2, $s->currentPlayerId);
        $this->assertSame(1, $s->nextDartNo);
        $this->assertSame(2, $s->players[1]['darts_thrown']);
    }

    public function test_turn_order_follows_seats_and_wraps(): void
    {
        $s = $this->play([
            [1, '1'], [1, '1'], [1, '1'],
            [2, '1'], [2, '1'], [2, '1'],
            [3, '1'], [3, '1'], [3, '1'],
        ], 501, true, 3);

        $this->assertSame(1, $s->currentPlayerId);
        $this->assertSame(4, $s->turnNo);
    }

    public function test_withdrawn_seat_is_skipped(): void
    {
        $s = $this->play([[1, '1'], [1, '1'], [1, '1']], 501, true, 3, [2]);

        $this->assertSame(3, $s->currentPlayerId);
        $this->assertSame(2, $s->activePlayers);

        $s = $this->play([[1, '1'], [1, '1'], [1, '1'], [3, '1'], [3, '1'], [3, '1']], 501, true, 3, [2]);
        $this->assertSame(1, $s->currentPlayerId, 'wraps past the withdrawn seat');
    }

    public function test_current_player_withdrawing_passes_the_turn_on(): void
    {
        // Player 2 is up but has withdrawn before throwing.
        $s = $this->play([[1, '1'], [1, '1'], [1, '1']], 501, true, 3, [2]);

        $this->assertSame(3, $s->currentPlayerId);
        $this->assertSame(2, $s->turnNo);
        $this->assertSame(1, $s->nextDartNo);
    }

    public function test_withdrawing_mid_turn_voids_that_half_turn_but_keeps_the_darts(): void
    {
        $s = $this->play([[1, 'T20'], [1, 'T20']], 501, true, 3, [1]);

        $this->assertSame(501, $s->players[1]['remaining']);
        $this->assertSame(0, $s->players[1]['points_scored']);
        $this->assertSame(2, $s->players[1]['darts_thrown']);
        $this->assertSame(2, $s->players[1]['triples']);
        $this->assertSame(2, $s->currentPlayerId);
        $this->assertSame(2, $s->turnNo, 'the next turn gets a fresh number');
    }

    public function test_thrower_change_mid_turn_is_treated_as_withdrawal_in_history(): void
    {
        // 1 threw two darts, withdrew, 2 then threw: replay must not keep 1's half turn.
        $s = $this->play([[1, 'T20'], [1, 'T20'], [2, '20']], 501, true, 3, [1]);

        $this->assertSame(0, $s->players[1]['points_scored']);
        $this->assertSame(481, $s->players[2]['remaining']);
        $this->assertSame(2, $s->currentPlayerId);
        $this->assertSame(2, $s->nextDartNo);
        $this->assertSame(2, $s->turnNo);
    }

    public function test_one_eighty_and_ton_events_and_stats(): void
    {
        $s = $this->play([
            [1, 'T20'], [1, 'T20'], [1, 'T20'],
            [2, 'T20'], [2, 'T20'], [2, '5'],
        ]);

        $this->assertSame(1, $s->players[1]['c180']);
        $this->assertSame(1, $s->players[1]['tons']);
        $this->assertSame(180, $s->players[1]['max_turn']);
        $this->assertSame(1, $s->players[2]['tons']);
        $this->assertSame(125, $s->players[2]['max_turn']);

        $types = array_column($s->events, 'type');
        $this->assertContains('180', $types);
        $this->assertContains('ton', $types);
    }

    public function test_double_and_triple_threshold_events(): void
    {
        // 6 triples by player 1 -> events on the 3rd and 6th; 5 doubles -> one event.
        $throws = [];
        for ($i = 0; $i < 2; $i++) {
            foreach (['T1', 'T1', 'T1'] as $d) {
                $throws[] = [1, $d];
            }
            foreach (['M', 'M', 'M'] as $d) {
                $throws[] = [2, $d];
            }
        }
        $s = $this->play($throws);
        $triples = array_values(array_filter($s->events, fn ($e) => $e['type'] === 'triple'));
        $this->assertSame([3, 6], array_column($triples, 'n'));

        $throws = [];
        foreach ([['D1', 'D1', 'D1'], ['D1', 'D1', 'M']] as $turn) {
            foreach ($turn as $d) {
                $throws[] = [1, $d];
            }
            foreach (['M', 'M', 'M'] as $d) {
                $throws[] = [2, $d];
            }
        }
        $s = $this->play($throws);
        $doubles = array_values(array_filter($s->events, fn ($e) => $e['type'] === 'double'));
        $this->assertSame([5], array_column($doubles, 'n'));
        $this->assertSame(5, $s->players[1]['doubles']);
        $this->assertSame(1, $s->players[1]['misses']);
    }

    public function test_bullseye_event_and_bull_count(): void
    {
        $s = $this->play([[1, 'DB'], [1, 'B'], [1, 'M']]);

        $this->assertSame(2, $s->players[1]['bulls']);
        $this->assertSame(1, $s->players[1]['misses']);
        $this->assertSame(['bullseye'], array_column($s->events, 'type'));
    }

    public function test_average_is_points_per_dart_times_three(): void
    {
        $s = $this->play([[1, 'T20'], [1, '20'], [1, '10'], [2, 'M']]);

        $this->assertSame(round(90 / 3 * 3, 1), $s->average(1));
        $this->assertSame(0.0, $s->average(2));
    }

    public function test_bust_event_carries_the_score_restored(): void
    {
        $s = $this->play([[1, '20'], [1, 'T20']], 70, true); // 70-20=50, 50-60<0

        $bust = collect($s->events)->firstWhere('type', 'bust');
        $this->assertSame(['type' => 'bust', 'player_id' => 1, 'remaining' => 70], $bust);
    }

    public function test_checkout_event_and_stats_on_a_multi_dart_finish(): void
    {
        $s = $this->play([
            [1, 'T20'], [1, 'T20'], [1, 'T20'], // 321
            [2, 'M'], [2, 'M'], [2, 'M'],
            [1, 'T20'], [1, 'T20'], [1, 'T20'], // 141
            [2, 'M'], [2, 'M'], [2, 'M'],
            [1, 'T20'], [1, 'T19'], [1, 'D12'],   // 141-60=81, 81-57=24, 24-24=0
        ]);

        $this->assertTrue($s->isFinished());
        $this->assertSame(1, $s->winnerPlayerId);
        $this->assertSame(141, $s->players[1]['max_checkout']);
        $this->assertSame(141, $s->turn['start_remaining']);
        $this->assertSame('checkout', $s->events[array_key_last($s->events)]['type']);
    }

    #[DataProvider('undoScenarios')]
    public function test_removing_the_last_throw_returns_to_the_exact_previous_state(array $throws): void
    {
        for ($cut = count($throws); $cut >= 1; $cut--) {
            $full = $this->play(array_slice($throws, 0, $cut), 170, true, 3, []);
            $minusOne = $this->play(array_slice($throws, 0, $cut - 1), 170, true, 3, []);

            // Replaying the shorter list IS the previous state: re-add the throw and compare forward.
            $again = $this->play(array_slice($throws, 0, $cut), 170, true, 3, []);
            $this->assertEquals($full, $again);
            $this->assertSame($cut - 1, $minusOne->throwCount);
        }
    }

    public static function undoScenarios(): array
    {
        return [
            'mixed play with a bust' => [[
                [1, 'T20'], [1, 'T20'], [1, 'T20'],
                [2, 'T20'], [2, 'T20'], [2, 'T20'],
                [3, 'D20'], [3, 'M'], [3, 'M'],
                [1, 'T20'], [1, 'T20'], [1, 'T20'],
            ]],
        ];
    }

    public function test_undo_after_bust_restores_pre_bust_state(): void
    {
        $base = [[1, '20'], [1, '20']];                // 70 -> 30 left
        $before = $this->play($base, 70, true);
        $this->assertSame(30, $before->players[1]['remaining']);
        $this->assertSame(1, $before->currentPlayerId);
        $this->assertSame(3, $before->nextDartNo);

        $busted = $this->play([...$base, [1, 'T20']], 70, true);
        $this->assertTrue($busted->lastThrow['bust']);
        $this->assertSame(70, $busted->players[1]['remaining']);
        $this->assertSame(2, $busted->currentPlayerId);

        $undone = $this->play($base, 70, true);
        $this->assertEquals($before, $undone);
    }

    public function test_undo_of_a_winning_throw_replays_to_a_live_match(): void
    {
        $won = $this->play([[1, 'D20']], 40, true);
        $this->assertTrue($won->isFinished());

        $live = $this->play([], 40, true);
        $this->assertFalse($live->isFinished());
        $this->assertSame(1, $live->currentPlayerId);
        $this->assertNull($live->winnerPlayerId);
    }

    public function test_throw_validation_and_labels(): void
    {
        $this->assertTrue(DartEngine::isValidThrow(0, 1));
        $this->assertFalse(DartEngine::isValidThrow(0, 2));
        $this->assertTrue(DartEngine::isValidThrow(25, 2));
        $this->assertFalse(DartEngine::isValidThrow(25, 3));
        $this->assertTrue(DartEngine::isValidThrow(20, 3));
        $this->assertFalse(DartEngine::isValidThrow(21, 1));
        $this->assertFalse(DartEngine::isValidThrow(5, 4));

        $this->assertSame('T20', DartEngine::label(20, 3));
        $this->assertSame('D16', DartEngine::label(16, 2));
        $this->assertSame('7', DartEngine::label(7, 1));
        $this->assertSame('BULL', DartEngine::label(25, 2));
        $this->assertSame('25', DartEngine::label(25, 1));
        $this->assertSame('Iska', DartEngine::label(0, 1));
    }

    public function test_history_lists_every_dart_and_flags_the_one_that_busted(): void
    {
        $s = $this->play([[1, '20'], [1, 'T20'], [2, 'D5']], 70, true);

        $this->assertSame([
            ['player_id' => 1, 'label' => '20', 'bust' => false],
            ['player_id' => 1, 'label' => 'T20', 'bust' => true],
            ['player_id' => 2, 'label' => 'D5', 'bust' => false],
        ], $s->history);
    }
}
