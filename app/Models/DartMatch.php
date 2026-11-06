<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DartMatch extends Model
{
    public const STATUS_LOBBY = 'lobby';

    public const STATUS_PLAYING = 'playing';

    public const STATUS_FINISHED = 'finished';

    public const STATUS_ABANDONED = 'abandoned';

    public const STATUS_CANCELLED = 'cancelled';

    public const END_CHECKOUT = 'checkout';

    public const END_HOST_ENDED = 'host_ended';

    public const END_STALE = 'stale';

    public const END_ALL_LEFT = 'all_left';

    /** Statuses in which a room code is taken (the partial unique index mirrors this). */
    public const OPEN_STATUSES = [self::STATUS_LOBBY, self::STATUS_PLAYING];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'double_out' => 'boolean',
            'counts_for_stats' => 'boolean',
            'voided_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(DartPlayer::class)->orderBy('seat_order');
    }

    public function throws(): HasMany
    {
        return $this->hasMany(DartThrow::class)->orderBy('turn_no')->orderBy('dart_no');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
