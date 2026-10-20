<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GuestMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'visit_id',
        'table_id',
        'ip_address',
        'content',
        'is_read',
        'read_at',
        'member_id',
        'is_suppressed',
        'telegram_message_id',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'is_suppressed' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    // Named storeTable(), not table() — Eloquent's base Model class already
    // has a protected $table property holding the DB table name ("guest_
    // messages"); a relation called table() would be shadowed by it whenever
    // accessed as $this->table from inside this class, silently resolving to
    // that string instead of the relation.
    public function storeTable(): BelongsTo
    {
        return $this->belongsTo(StoreTable::class, 'table_id');
    }

    public function songRequest(): HasOne
    {
        return $this->hasOne(SongRequest::class);
    }

    /**
     * "🪑 Masa 7" line for Telegram messages, or an explicit "bilinmiyor" when
     * this message wasn't attached to a QR'd table (e.g. opened the menu
     * link directly rather than scanning a table's code).
     */
    public function telegramTableLine(): string
    {
        $table = '🪑 Masa: '.($this->storeTable?->name ?? 'Bilinmiyor');

        return $this->member?->nickname ? "👤 {$this->member->nickname} · {$table}" : $table;
    }

    /**
     * The "🚫 Engelle" row under a Telegram notification (callback `mb:{message}:a`),
     * or a dead "engellendi" label once the sender is banned. Empty for non-members.
     */
    public function telegramMemberRows(): array
    {
        if (! $this->member) {
            return [];
        }

        return $this->member->isBanned()
            ? [[['text' => "🚫 {$this->member->nickname} engellendi", 'callback_data' => "mb:{$this->id}:-"]]]
            : [[['text' => '🚫 Engelle', 'callback_data' => "mb:{$this->id}:a"]]];
    }
}
