<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DartThrow extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function match(): BelongsTo
    {
        return $this->belongsTo(DartMatch::class, 'dart_match_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(DartPlayer::class, 'dart_player_id');
    }
}
