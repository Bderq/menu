<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservedNickname extends Model
{
    protected $fillable = ['nickname', 'nickname_key', 'note', 'member_id'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
