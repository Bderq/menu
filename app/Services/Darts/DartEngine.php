<?php

namespace App\Services\Darts;

/**
 * Pure darts rules (x01, single leg). No database: the match is the list of
 * throws, and score, turn order, busts and statistics are all derived by
 * replaying it. "Undo" is therefore just replaying one throw less.
 *
 * Throws are expected to be valid already (the service rejects bad input).
 */
class DartEngine
{
    public const STATUS_PLAYING = 'playing';

    public const STATUS_FINISHED = 'finished';

    private const DOUBLE_MILESTONES = [5, 10, 15, 20];

    private const TRIPLE_MILESTONES = [3, 6, 9, 12];

    /** Is this segment/multiplier pair something a dart board can produce? */
    public static function isValidThrow(int $segment, int $multiplier): bool
    {
        return match (true) {
            $segment === 0 => $multiplier === 1,
            $segment === 25 => in_array($multiplier, [1, 2], true),
            $segment >= 1 && $segment <= 20 => $multiplier >= 1 && $multiplier <= 3,
            default => false,
        };
    }

    /** "T20", "D16", "20", "BULL", "25", "Iska". */
    public static function label(int $segment, int $multiplier): string
    {
        if ($segment === 0) {
            return 'Iska';
        }

        if ($segment === 25) {
            return $multiplier === 2 ? 'BULL' : '25';
        }

        return ($multiplier === 2 ? 'D' : ($multiplier === 3 ? 'T' : '')).$segment;
    }

    /**
     * @param  list<array{id: int, seat_order: int, left?: bool}>  $seats
     * @param  list<array{player_id: int, segment: int, multiplier: int}>  $throws  in the order thrown
     */
    public function replay(int $mode, bool $doubleOut, array $seats, array $throws): DartState
    {
        usort($seats, fn ($a, $b) => $a['seat_order'] <=> $b['seat_order']);
        $order = array_column($seats, 'id');
        $leftIds = [];

        $players = [];
        foreach ($seats as $seat) {
            $players[$seat['id']] = [
                'remaining' => $mode,
                'darts_thrown' => 0,
                'points_scored' => 0,
                'doubles' => 0,
                'triples' => 0,
                'bulls' => 0,
                'misses' => 0,
                'tons' => 0,
                'max_turn' => 0,
                'max_checkout' => 0,
                'c180' => 0,
                'left' => (bool) ($seat['left'] ?? false),
            ];

            if ($players[$seat['id']]['left']) {
                $leftIds[$seat['id']] = true;
            }
        }

        $events = [];
        $turn = null;            // the turn being played (or the last one played)
        $turnsStarted = 0;
        $winner = null;
        $lastThrow = null;
        $history = [];

        foreach ($throws as $throw) {
            $pid = $throw['player_id'];

            // A new turn starts after a finished one, or when the thrower changed
            // under an unfinished one (its owner withdrew mid-turn).
            if ($turn === null || $turn['complete'] || $turn['player_id'] !== $pid) {
                if ($turn !== null && ! $turn['complete']) {
                    $this->abortTurn($players, $turn);
                }

                $turnsStarted++;
                $turn = [
                    'player_id' => $pid,
                    'turn_no' => $turnsStarted,
                    'darts' => [],
                    'points' => 0,
                    'start' => $players[$pid]['remaining'],
                    'complete' => false,
                    'bust' => false,
                ];
            }

            $segment = $throw['segment'];
            $multiplier = $throw['multiplier'];
            $value = $segment * $multiplier;
            $p = &$players[$pid];
            $after = $p['remaining'] - $value;

            $bust = $after < 0
                || ($doubleOut && $after === 1)
                || ($doubleOut && $after === 0 && $multiplier !== 2);

            $p['darts_thrown']++;
            $turn['darts'][] = ['segment' => $segment, 'multiplier' => $multiplier, 'score' => $value];

            if ($segment === 0) {
                $p['misses']++;
            } elseif ($segment === 25) {
                $p['bulls']++;

                if ($multiplier === 2) {
                    $events[] = ['type' => 'bullseye', 'player_id' => $pid];
                }
            } elseif ($multiplier === 2) {
                $p['doubles']++;

                if (in_array($p['doubles'], self::DOUBLE_MILESTONES, true)) {
                    $events[] = ['type' => 'double', 'player_id' => $pid, 'n' => $p['doubles']];
                }
            } elseif ($multiplier === 3) {
                $p['triples']++;

                if (in_array($p['triples'], self::TRIPLE_MILESTONES, true)) {
                    $events[] = ['type' => 'triple', 'player_id' => $pid, 'n' => $p['triples']];
                }
            }

            $lastThrow = [
                'player_id' => $pid,
                'segment' => $segment,
                'multiplier' => $multiplier,
                'label' => self::label($segment, $multiplier),
                'bust' => $bust,
            ];

            $history[] = ['player_id' => $pid, 'label' => $lastThrow['label'], 'bust' => $bust];

            if ($bust) {
                // The whole turn is void: back to the score it started with, turn ends now.
                $p['points_scored'] -= $turn['points'];
                $p['remaining'] = $turn['start'];
                $turn['points'] = 0;
                $turn['bust'] = true;
                $turn['complete'] = true;
                $events[] = ['type' => 'bust', 'player_id' => $pid, 'remaining' => $turn['start']];
            } else {
                $p['remaining'] = $after;
                $p['points_scored'] += $value;
                $turn['points'] += $value;

                if ($after === 0) {
                    $turn['complete'] = true;
                    $this->closeTurnStats($p, $turn, $events);
                    $p['max_checkout'] = max($p['max_checkout'], $turn['start']);
                    $events[] = ['type' => 'checkout', 'player_id' => $pid, 'from' => $turn['start']];
                    $winner = $pid;
                } elseif (count($turn['darts']) === 3) {
                    $turn['complete'] = true;
                    $this->closeTurnStats($p, $turn, $events);
                }
            }

            unset($p);

            if ($winner !== null) {
                break;
            }
        }

        // The player whose turn was open has withdrawn since: that half turn is void.
        if ($winner === null && $turn !== null && ! $turn['complete'] && isset($leftIds[$turn['player_id']])) {
            $this->abortTurn($players, $turn);
        }

        $active = count(array_filter($players, fn ($p) => ! $p['left']));

        if ($winner !== null) {
            return new DartState(
                DartEngine::STATUS_FINISHED, $players, null, $turnsStarted, 1, $this->turnView($turn),
                $winner, $events, count($throws), $lastThrow, $active, $history,
            );
        }

        [$current, $turnNo, $dartNo] = $this->next($order, $leftIds, $turn, $turnsStarted);

        $view = null;
        if ($current !== null) {
            $view = $turn !== null && ! $turn['complete'] && $turn['player_id'] === $current
                ? $this->turnView($turn)
                : [
                    'player_id' => $current,
                    'turn_no' => $turnNo,
                    'darts' => [],
                    'points' => 0,
                    'start_remaining' => $players[$current]['remaining'],
                ];
        }

        return new DartState(
            DartEngine::STATUS_PLAYING, $players, $current, $turnNo, $dartNo, $view,
            null, $events, count($throws), $lastThrow, $active, $history,
        );
    }

    /**
     * Who throws next, with that turn's number and the dart number within it.
     *
     * @param  list<int>  $order
     * @param  array<int, true>  $leftIds
     * @param  array<string, mixed>|null  $turn
     * @return array{0: ?int, 1: int, 2: int}
     */
    private function next(array $order, array $leftIds, ?array $turn, int $turnsStarted): array
    {
        // Mid-turn and still in the game: same player keeps throwing.
        if ($turn !== null && ! $turn['complete'] && ! isset($leftIds[$turn['player_id']])) {
            return [$turn['player_id'], $turn['turn_no'], count($turn['darts']) + 1];
        }

        $count = count($order);
        $from = $turn === null ? -1 : array_search($turn['player_id'], $order, true);

        for ($i = 1; $i <= $count; $i++) {
            $candidate = $order[($from + $i) % $count];

            if (! isset($leftIds[$candidate])) {
                return [$candidate, $turnsStarted + 1, 1];
            }
        }

        return [null, $turnsStarted + 1, 1];
    }

    /** Points of a finished (not busted) turn: tons, 180s and the best turn. */
    private function closeTurnStats(array &$p, array $turn, array &$events): void
    {
        $points = $turn['points'];
        $p['max_turn'] = max($p['max_turn'], $points);

        if ($points === 180) {
            $p['c180']++;
            $p['tons']++;
            $events[] = ['type' => '180', 'player_id' => $turn['player_id']];
        } elseif ($points >= 100) {
            $p['tons']++;
            $events[] = ['type' => 'ton', 'player_id' => $turn['player_id'], 'points' => $points];
        }
    }

    /** A turn cut short by withdrawal: its darts stay counted, its points do not. */
    private function abortTurn(array &$players, array &$turn): void
    {
        $p = &$players[$turn['player_id']];
        $p['points_scored'] -= $turn['points'];
        $p['remaining'] = $turn['start'];
        $turn['points'] = 0;
        $turn['complete'] = true;
    }

    private function turnView(array $turn): array
    {
        return [
            'player_id' => $turn['player_id'],
            'turn_no' => $turn['turn_no'],
            'darts' => $turn['darts'],
            'points' => $turn['points'],
            'start_remaining' => $turn['start'],
        ];
    }
}
