<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DartPlayer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_host' => 'boolean',
            'left_at' => 'datetime',
        ];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(DartMatch::class, 'dart_match_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function isLeft(): bool
    {
        return $this->left_at !== null;
    }
}
