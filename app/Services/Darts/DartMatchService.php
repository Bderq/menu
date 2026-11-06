<?php

namespace App\Services\Darts;

use App\Models\DartMatch;
use App\Models\DartPlayer;
use App\Models\DartThrow;
use App\Models\Member;
use App\Models\ReservedNickname;
use App\Models\Store;
use App\Models\Visitor;
use App\Services\Members\Membership;
use App\Services\Members\NicknameService;
use App\Services\SongVoteService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Rooms, seats and throws. The server is the authority: every write happens in
 * a transaction holding a row lock on the match, and the state a client sees is
 * always rebuilt by replaying the stored throws through DartEngine.
 *
 * "Who is this" is always the cookie visitor (never a client-sent id); a member
 * seat needs a logged-in member who has a nickname.
 */
class DartMatchService
{
    public const MAX_PLAYERS = 4;

    public const LOBBY_STALE_MINUTES = 30;

    public const PLAYING_STALE_MINUTES = 60;

    private const EVENTS_SHOWN = 6;

    private const HISTORY_SHOWN = 15;

    public function __construct(
        private readonly DartEngine $engine,
        private readonly NicknameService $nicknames,
        private readonly SongVoteService $visitors,
    ) {}

    // ---------------------------------------------------------------- identity

    /** @return array{0: ?Visitor, 1: ?Member} the cookie visitor and, when it counts, its member */
    public function actor(Request $request): array
    {
        $visitor = $this->visitors->visitorFromRequest($request);
        $member = $visitor?->member;

        // Membership off (or this browser not in test mode): everyone plays as a guest.
        if (! $member || ! Membership::enabled($request) || ! $member->hasNickname() || $member->isBanned()) {
            $member = null;
        }

        return [$visitor, $member];
    }

    // ----------------------------------------------------------------- lobbies

    /** @return array<string, mixed> */
    public function create(Store $store, Visitor $visitor, ?Member $member, ?string $name): array
    {
        $this->closeStale($store);

        if ($open = $this->openSeat($store, $visitor)) {
            throw new DartException('Zaten açık bir odan var.', 409, ['resume_code' => $open->match->code]);
        }

        $display = $member ? $member->nickname : $this->guestName($name, []);

        for ($attempt = 0; $attempt < 15; $attempt++) {
            try {
                $player = DB::transaction(function () use ($store, $visitor, $member, $display) {
                    $match = DartMatch::create([
                        'store_id' => $store->id,
                        'code' => (string) random_int(1000, 9999),
                        'status' => DartMatch::STATUS_LOBBY,
                        'mode' => 501,
                        'double_out' => true,
                        'version' => 1,
                        'last_activity_at' => now(),
                    ]);

                    return DartPlayer::create([
                        'dart_match_id' => $match->id,
                        'visitor_id' => $visitor->id,
                        'member_id' => $member?->id,
                        'name' => $display,
                        'seat_order' => 0,
                        'is_host' => true,
                    ]);
                });

                return $this->state($player->match()->first(), $player);
            } catch (UniqueConstraintViolationException) {
                // That 4-digit code is taken by an open room in this branch: draw another.
            }
        }

        throw new DartException('Şu an oda açılamadı, biraz sonra tekrar dene.', 503);
    }

    /** @return array<string, mixed> */
    public function join(Store $store, Visitor $visitor, ?Member $member, string $code, ?string $name): array
    {
        $this->closeStale($store);

        $playerId = DB::transaction(function () use ($store, $visitor, $member, $code, $name) {
            $match = DartMatch::where('store_id', $store->id)
                ->where('code', $code)
                ->whereIn('status', DartMatch::OPEN_STATUSES)
                ->lockForUpdate()
                ->first();

            if (! $match) {
                throw new DartException('Bu kodda açık oda yok.', 404);
            }

            // Same phone again: back to its own seat (reconnect).
            if ($mine = $match->players()->where('visitor_id', $visitor->id)->first()) {
                return $mine->id;
            }

            if ($elsewhere = $this->openSeat($store, $visitor)) {
                throw new DartException('Zaten başka bir odadasın.', 409, ['resume_code' => $elsewhere->match->code]);
            }

            if ($match->status !== DartMatch::STATUS_LOBBY) {
                throw new DartException('Maç başlamış.', 409);
            }

            $players = $match->players()->get();

            if ($players->count() >= self::MAX_PLAYERS) {
                throw new DartException('Oda dolu (en fazla '.self::MAX_PLAYERS.' oyuncu).', 409);
            }

            if ($member && $players->contains('member_id', $member->id)) {
                throw new DartException('Bu hesapla odada zaten bir koltuk var.', 409);
            }

            $display = $member ? $member->nickname : $this->guestName($name, $players->pluck('name')->all());

            if ($member && $players->contains(fn ($p) => $this->nicknames->key($p->name) === $this->nicknames->key($display))) {
                throw new DartException('Bu ad odada zaten var.', 409);
            }

            $player = DartPlayer::create([
                'dart_match_id' => $match->id,
                'visitor_id' => $visitor->id,
                'member_id' => $member?->id,
                'name' => $display,
                'seat_order' => ((int) $players->max('seat_order')) + 1,
                'is_host' => false,
            ]);

            $this->touch($match);

            return $player->id;
        });

        $player = DartPlayer::findOrFail($playerId);

        return $this->state($player->match()->first(), $player);
    }

    /** @return array<string, mixed> */
    public function updateSettings(Store $store, string $code, Visitor $visitor, ?int $mode, ?bool $doubleOut): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) use ($mode, $doubleOut) {
            $this->requireHost($match, $me);
            $this->requireStatus($match, $me, DartMatch::STATUS_LOBBY, 'Ayarlar yalnızca oyun başlamadan değişir.');

            $match->fill(array_filter(['mode' => $mode, 'double_out' => $doubleOut], fn ($v) => $v !== null));
            $this->touch($match);
        });
    }

    /** @return array<string, mixed> */
    public function start(Store $store, string $code, Visitor $visitor): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) {
            $this->requireHost($match, $me);
            $this->requireStatus($match, $me, DartMatch::STATUS_LOBBY, 'Maç zaten başladı.');

            $count = $match->players()->count();

            if ($count < 2) {
                throw $this->conflict($match, $me, 'Başlamak için en az 2 oyuncu gerekir.', 422);
            }

            $match->status = DartMatch::STATUS_PLAYING;
            $match->player_count = $count;
            $match->started_at = now();
            $this->touch($match);
        });
    }

    /** Lobby only. The host leaving closes the room. @return array<string, mixed> */
    public function leave(Store $store, string $code, Visitor $visitor): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) {
            $this->requireStatus($match, $me, DartMatch::STATUS_LOBBY, 'Maç başladı: odadan çıkmak yerine çekilebilirsin.');

            if ($me->is_host) {
                $match->status = DartMatch::STATUS_CANCELLED;
                $match->end_reason = DartMatch::END_HOST_ENDED;
                $match->finished_at = now();
            } else {
                $me->delete();
            }

            $this->touch($match);
        }, afterSeatGone: true);
    }

    // -------------------------------------------------------------------- play

    /** @return array<string, mixed> */
    public function throwDart(Store $store, string $code, Visitor $visitor, int $segment, int $multiplier, int $throwCount): array
    {
        if (! DartEngine::isValidThrow($segment, $multiplier)) {
            throw new DartException('Geçersiz ok.', 422);
        }

        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) use ($segment, $multiplier, $throwCount) {
            $this->requireStatus($match, $me, DartMatch::STATUS_PLAYING, 'Maç şu an oynanmıyor.');

            [$players, $throws] = $this->loadForReplay($match);
            $state = $this->replayState($match, $players, $throws);

            if ($state->currentPlayerId !== $me->id) {
                throw $this->conflict($match, $me, 'Sıra sende değil.');
            }

            if ($throwCount !== $state->throwCount) {
                throw $this->conflict($match, $me, 'Ekran güncel değildi, durum yenilendi.');
            }

            DartThrow::create([
                'dart_match_id' => $match->id,
                'dart_player_id' => $me->id,
                'turn_no' => $state->turnNo,
                'dart_no' => $state->nextDartNo,
                'segment' => $segment,
                'multiplier' => $multiplier,
            ]);

            $throws[] = ['player_id' => $me->id, 'segment' => $segment, 'multiplier' => $multiplier];
            $after = $this->replayState($match, $players, $throws);

            if ($after->isFinished()) {
                $this->finalize($match, $players, $after);
            }

            $this->touch($match);
        });
    }

    /** Remove the last throw: by whoever threw it, or the host. @return array<string, mixed> */
    public function undo(Store $store, string $code, Visitor $visitor): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) {
            $this->requireStatus($match, $me, DartMatch::STATUS_PLAYING, 'Maç şu an oynanmıyor.');

            $last = DartThrow::where('dart_match_id', $match->id)->orderByDesc('turn_no')->orderByDesc('dart_no')->first();

            if (! $last) {
                throw $this->conflict($match, $me, 'Geri alınacak ok yok.');
            }

            $thrower = DartPlayer::find($last->dart_player_id);

            if ($thrower?->isLeft() || ($last->dart_player_id !== $me->id && ! $me->is_host)) {
                throw $this->conflict($match, $me, 'Bu oku geri alamazsın.', 403);
            }

            $last->delete();
            $this->touch($match);
        });
    }

    /** Step out of a running match; the rest play on while two or more remain. @return array<string, mixed> */
    public function withdraw(Store $store, string $code, Visitor $visitor): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) {
            $this->requireStatus($match, $me, DartMatch::STATUS_PLAYING, 'Çekilmek için maç sürüyor olmalı.');

            if ($me->isLeft()) {
                return;
            }

            $me->update(['left_at' => now()]);

            if ($match->players()->whereNull('left_at')->count() < 2) {
                $this->close($match, DartMatch::STATUS_ABANDONED, DartMatch::END_ALL_LEFT);
            }

            $this->touch($match);
        });
    }

    /** Host ends the room: a lobby is cancelled, a running match counts as unfinished. @return array<string, mixed> */
    public function end(Store $store, string $code, Visitor $visitor): array
    {
        return $this->mutate($store, $code, $visitor, function (DartMatch $match, DartPlayer $me) {
            $this->requireHost($match, $me);

            if ($match->status === DartMatch::STATUS_LOBBY) {
                $this->close($match, DartMatch::STATUS_CANCELLED, DartMatch::END_HOST_ENDED);
            } else {
                $this->requireStatus($match, $me, DartMatch::STATUS_PLAYING, 'Maç zaten bitti.');
                $this->close($match, DartMatch::STATUS_ABANDONED, DartMatch::END_HOST_ENDED);
            }

            $this->touch($match);
        });
    }

    // ----------------------------------------------------------------- reading

    /**
     * What this phone should draw, or ['changed' => false] when it already has `$since`.
     * A stale room is closed here (lazily) so it is right even when no scheduler runs.
     *
     * @return array<string, mixed>
     */
    public function show(Store $store, string $code, Visitor $visitor, ?int $since): array
    {
        $seat = $this->seatFor($store, $code, $visitor);

        if (! $seat) {
            throw new DartException('Maç kapandı.', 404);
        }

        $match = DartMatch::findOrFail($seat->dart_match_id);

        if ($match->isOpen() && $this->isStale($match)) {
            DB::transaction(function () use ($match) {
                $locked = DartMatch::lockForUpdate()->find($match->id);

                if ($this->isStale($locked)) {
                    $this->closeStaleMatch($locked);
                }
            });

            $match->refresh();
        }

        if ($since !== null && $since === $match->version) {
            return ['changed' => false, 'version' => $match->version];
        }

        return $this->state($match, $seat);
    }

    /** The open room (lobby or playing) this phone sits in at a branch, if any. */
    public function resumeCode(Store $store, ?Visitor $visitor): ?string
    {
        if (! $visitor) {
            return null;
        }

        $this->closeStale($store);

        return $this->openSeat($store, $visitor)?->match->code;
    }

    // ------------------------------------------------------------------- state

    /**
     * The full picture for one seat. Never contains visitor ids, e-mail,
     * real names or Google ids: only nickname / guest name and a badge.
     *
     * @return array<string, mixed>
     */
    public function state(DartMatch $match, DartPlayer $me): array
    {
        $match = $match->fresh();
        [$players, $throws] = $this->loadForReplay($match);
        $state = $this->replayState($match, $players, $throws);
        $playing = $match->status === DartMatch::STATUS_PLAYING;
        $names = $players->pluck('name', 'id');

        $list = $players->map(function (DartPlayer $p) use ($state, $match) {
            $s = $state->players[$p->id];

            return [
                'id' => $p->id,
                'name' => $p->name,
                'member' => $p->member_id !== null,
                'host' => (bool) $p->is_host,
                'left' => $p->isLeft(),
                'remaining' => $s['remaining'],
                'avg' => $state->average($p->id),
                'darts' => $s['darts_thrown'],
                'doubles' => $s['doubles'],
                'triples' => $s['triples'],
                'bulls' => $s['bulls'],
                'misses' => $s['misses'],
                'tons' => $s['tons'],
                'max_checkout' => $s['max_checkout'],
                'c180' => $s['c180'],
                'result' => $match->status === DartMatch::STATUS_FINISHED ? $p->result : null,
            ];
        })->values()->all();

        $canThrow = $playing && $state->currentPlayerId === $me->id && ! $me->isLeft();
        $last = $state->lastThrow;
        $canUndo = $playing && $last !== null
            && ! ($state->players[$last['player_id']]['left'] ?? true)
            && ($last['player_id'] === $me->id || $me->is_host);

        $events = collect($state->events)
            ->map(fn (array $e) => $this->eventText($e, $names[$e['player_id']] ?? '?'))
            ->take(-self::EVENTS_SHOWN)
            ->reverse()
            ->values()
            ->all();

        return [
            'changed' => true,
            'version' => $match->version,
            'throw_count' => $state->throwCount,
            'match' => [
                'code' => $match->code,
                'status' => $match->status,
                'end_reason' => $match->end_reason,
                'mode' => (int) $match->mode,
                'double_out' => (bool) $match->double_out,
                'is_host' => (bool) $me->is_host,
                'me' => $me->id,
                'max_players' => self::MAX_PLAYERS,
                'counted' => $match->status === DartMatch::STATUS_FINISHED ? (bool) $match->counts_for_stats : null,
            ],
            'players' => $list,
            'turn' => $playing ? $state->turn : null,
            'can_throw' => $canThrow,
            'can_undo' => $canUndo,
            'last_throw' => $last ? ['player_id' => $last['player_id'], 'label' => $last['label'], 'bust' => $last['bust']] : null,
            'events' => $events,
            'history' => array_slice($state->history, -self::HISTORY_SHOWN),
            'winner_id' => $match->winner_player_id,
        ];
    }

    // ---------------------------------------------------------------- internal

    /**
     * Run a write under the match's row lock and return the fresh state for the caller's seat.
     * `$afterSeatGone`: the action may delete the caller's own seat, so the state is rebuilt from a stub.
     *
     * @param  Closure(DartMatch, DartPlayer): mixed  $action
     * @return array<string, mixed>
     */
    private function mutate(Store $store, string $code, Visitor $visitor, Closure $action, bool $afterSeatGone = false): array
    {
        $seat = $this->seatFor($store, $code, $visitor);

        if (! $seat) {
            throw new DartException('Maç kapandı.', 404);
        }

        $staleClosed = false;

        $result = DB::transaction(function () use ($seat, $action, &$staleClosed, $afterSeatGone) {
            $match = DartMatch::lockForUpdate()->findOrFail($seat->dart_match_id);
            $me = DartPlayer::find($seat->id);

            if (! $me) {
                throw new DartException('Maç kapandı.', 404);
            }

            if ($match->isOpen() && $this->isStale($match)) {
                $this->closeStaleMatch($match);
                $staleClosed = true;

                return null;
            }

            $action($match, $me);

            if ($match->isDirty()) {
                $match->save();
            }

            return [$match->id, $me->id, $afterSeatGone && ! DartPlayer::whereKey($me->id)->exists()];
        });

        if ($staleClosed) {
            $match = DartMatch::findOrFail($seat->dart_match_id);

            throw new DartException('Oda uzun süre hareketsiz kaldığı için kapandı.', 409, $this->state($match, $seat));
        }

        [$matchId, $playerId, $gone] = $result;
        $match = DartMatch::findOrFail($matchId);

        // A lobby member who just left has no seat any more: answer with a bare "closed for you".
        if ($gone) {
            return ['changed' => true, 'left' => true, 'version' => $match->version];
        }

        return $this->state($match, DartPlayer::findOrFail($playerId));
    }

    private function seatFor(Store $store, string $code, Visitor $visitor): ?DartPlayer
    {
        return DartPlayer::query()
            ->where('visitor_id', $visitor->id)
            ->whereHas('match', fn ($q) => $q->where('store_id', $store->id)->where('code', $code))
            ->latest('id')
            ->first();
    }

    private function openSeat(Store $store, Visitor $visitor): ?DartPlayer
    {
        return DartPlayer::query()
            ->with('match')
            ->where('visitor_id', $visitor->id)
            ->whereNull('left_at')
            ->whereHas('match', fn ($q) => $q->where('store_id', $store->id)->whereIn('status', DartMatch::OPEN_STATUSES))
            ->latest('id')
            ->first();
    }

    private function requireHost(DartMatch $match, DartPlayer $me): void
    {
        if (! $me->is_host) {
            throw $this->conflict($match, $me, 'Bunu yalnızca oda kurucusu yapabilir.', 403);
        }
    }

    private function requireStatus(DartMatch $match, DartPlayer $me, string $status, string $message): void
    {
        if ($match->status !== $status) {
            throw $this->conflict($match, $me, $message);
        }
    }

    private function conflict(DartMatch $match, DartPlayer $me, string $message, int $status = 409): DartException
    {
        return new DartException($message, $status, $this->state($match, $me));
    }

    /** Bump the version every client compares against, and the staleness clock. */
    private function touch(DartMatch $match): void
    {
        $match->version = $match->version + 1;
        $match->last_activity_at = now();
        $match->save();
    }

    private function close(DartMatch $match, string $status, string $reason): void
    {
        $match->status = $status;
        $match->end_reason = $reason;
        $match->finished_at = now();
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, DartPlayer>, 1: list<array{player_id: int, segment: int, multiplier: int}>}
     */
    private function loadForReplay(DartMatch $match): array
    {
        $players = DartPlayer::where('dart_match_id', $match->id)->orderBy('seat_order')->get();

        $throws = DartThrow::where('dart_match_id', $match->id)
            ->orderBy('turn_no')->orderBy('dart_no')
            ->get(['dart_player_id', 'segment', 'multiplier'])
            ->map(fn ($t) => ['player_id' => $t->dart_player_id, 'segment' => $t->segment, 'multiplier' => $t->multiplier])
            ->all();

        return [$players, $throws];
    }

    /** @param  \Illuminate\Support\Collection<int, DartPlayer>  $players */
    private function replayState(DartMatch $match, $players, array $throws): DartState
    {
        return $this->engine->replay(
            (int) $match->mode,
            (bool) $match->double_out,
            $players->map(fn ($p) => ['id' => $p->id, 'seat_order' => $p->seat_order, 'left' => $p->isLeft()])->all(),
            $throws,
        );
    }

    /** @param  \Illuminate\Support\Collection<int, DartPlayer>  $players */
    private function finalize(DartMatch $match, $players, DartState $state): void
    {
        $match->status = DartMatch::STATUS_FINISHED;
        $match->end_reason = DartMatch::END_CHECKOUT;
        $match->finished_at = now();
        $match->winner_player_id = $state->winnerPlayerId;

        foreach ($players as $player) {
            $s = $state->players[$player->id];

            $player->update([
                'result' => $player->id === $state->winnerPlayerId ? 'won' : ($player->isLeft() ? 'withdrew' : 'lost'),
                'darts_thrown' => $s['darts_thrown'],
                'points_scored' => $s['points_scored'],
                'doubles' => $s['doubles'],
                'triples' => $s['triples'],
                'bulls' => $s['bulls'],
                'misses' => $s['misses'],
                'tons' => $s['tons'],
                'max_turn' => $s['max_turn'],
                'max_checkout' => $s['max_checkout'],
                'c180' => $s['c180'],
            ]);
        }

        // Only a finished match with two different members in it goes on anyone's record.
        $match->counts_for_stats = $match->voided_at === null
            && $players->whereNotNull('member_id')->pluck('member_id')->unique()->count() >= 2;
    }

    // ------------------------------------------------------------ stale rooms

    private function isStale(DartMatch $match): bool
    {
        $minutes = $match->status === DartMatch::STATUS_LOBBY ? self::LOBBY_STALE_MINUTES : self::PLAYING_STALE_MINUTES;

        return ($match->last_activity_at ?? $match->created_at)->lt(now()->subMinutes($minutes));
    }

    private function closeStaleMatch(DartMatch $match): void
    {
        $match->status = $match->status === DartMatch::STATUS_LOBBY ? DartMatch::STATUS_CANCELLED : DartMatch::STATUS_ABANDONED;
        $match->end_reason = DartMatch::END_STALE;
        $match->finished_at = now();
        $match->version = $match->version + 1;
        $match->save();
    }

    /**
     * Close every inactive room (of one branch, or all). Used lazily before codes are handed
     * out and by `darts:close-stale`. Returns how many rooms were closed.
     */
    public function closeStale(?Store $store = null): int
    {
        $closed = 0;

        foreach ([
            [DartMatch::STATUS_LOBBY, DartMatch::STATUS_CANCELLED, self::LOBBY_STALE_MINUTES],
            [DartMatch::STATUS_PLAYING, DartMatch::STATUS_ABANDONED, self::PLAYING_STALE_MINUTES],
        ] as [$from, $to, $minutes]) {
            $closed += DartMatch::query()
                ->where('status', $from)
                ->when($store, fn ($q) => $q->where('store_id', $store->id))
                ->where(fn ($q) => $q->where('last_activity_at', '<', now()->subMinutes($minutes))
                    ->orWhere(fn ($q) => $q->whereNull('last_activity_at')->where('created_at', '<', now()->subMinutes($minutes))))
                ->update([
                    'status' => $to,
                    'end_reason' => DartMatch::END_STALE,
                    'finished_at' => now(),
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
        }

        return $closed;
    }

    // ------------------------------------------------------------------- names

    /**
     * A guest's display name: tidied, 2-20 characters, and never a member's nickname
     * (or a reserved one) nor a name already in the room — a guest must not pass for a member.
     *
     * @param  list<string>  $taken  names already in the room
     */
    private function guestName(?string $name, array $taken): string
    {
        $name = strip_tags((string) $name);
        $name = preg_replace('/[\p{C}]+/u', '', $name) ?? '';
        $name = $this->nicknames->clean($name);
        $length = grapheme_strlen($name);

        if ($length === false || $length < 2 || $length > 20) {
            throw new DartException('Ad 2-20 karakter olmalı.', 422);
        }

        if (! preg_match('/\p{L}/u', $name)) {
            throw new DartException('Adda en az bir harf olmalı.', 422);
        }

        $key = $this->nicknames->key($name);

        if (Member::where('nickname_key', $key)->exists() || ReservedNickname::where('nickname_key', $key)->exists()) {
            throw new DartException('Bu ad bir üyeye ait, başka bir ad yaz.', 422);
        }

        // Offensive / official-looking names: the nickname rules (they apply from 3 characters).
        if ($length >= config('nicknames.min') && ($problem = $this->nicknames->problem($name))) {
            throw new DartException($problem, 422);
        }

        foreach ($taken as $other) {
            if ($this->nicknames->key($other) === $key) {
                throw new DartException('Bu ad odada zaten var.', 422);
            }
        }

        return $name;
    }

    /** @param  array<string, mixed>  $e */
    private function eventText(array $e, string $name): string
    {
        return match ($e['type']) {
            '180' => "{$name} 180 attı!",
            'ton' => "{$name} bir turda {$e['points']} yaptı",
            'bullseye' => "{$name} bullseye vurdu",
            'double' => "{$name} {$e['n']}. double okunu attı",
            'triple' => "{$name} {$e['n']}. triple okunu attı",
            'bust' => "{$name} bust yaptı, skor {$e['remaining']} kaldı",
            'checkout' => "{$name} {$e['from']} ile çıkış yaptı",
            default => $name,
        };
    }
}
