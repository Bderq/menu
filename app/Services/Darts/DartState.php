<?php

namespace App\Services\Darts;

/**
 * The result of replaying a match. Plain data: no database, no clock.
 *
 * players[id] = [remaining, darts_thrown, points_scored, doubles, triples, bulls,
 *                misses, tons, max_turn, max_checkout, c180, left]
 * turn        = [player_id, turn_no, darts[{segment, multiplier, score}], points, start_remaining]
 * events      = chronological list of [type, player_id, ...] (see DartEngine)
 * lastThrow   = [player_id, segment, multiplier, label, bust] | null
 */
class DartState
{
    /**
     * @param  array<int, array<string, mixed>>  $players
     * @param  array<string, mixed>|null  $turn
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, mixed>|null  $lastThrow
     */
    public function __construct(
        public readonly string $status,
        public readonly array $players,
        public readonly ?int $currentPlayerId,
        public readonly int $turnNo,
        public readonly int $nextDartNo,
        public readonly ?array $turn,
        public readonly ?int $winnerPlayerId,
        public readonly array $events,
        public readonly int $throwCount,
        public readonly ?array $lastThrow,
        public readonly int $activePlayers,
    ) {}

    public function isFinished(): bool
    {
        return $this->status === DartEngine::STATUS_FINISHED;
    }

    /** Points per dart x 3, or null before the first dart. */
    public function average(int $playerId): ?float
    {
        $p = $this->players[$playerId] ?? null;

        if (! $p || $p['darts_thrown'] === 0) {
            return null;
        }

        return round($p['points_scored'] / $p['darts_thrown'] * 3, 1);
    }
}
