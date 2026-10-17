<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    protected $fillable = [
        'google_sub',
        'name',
        'email',
        'phone',
        'nickname',
        'nickname_key',
        'nickname_changed_at',
        'banned_at',
        'last_seen_at',
        'privacy_notice_at',
        'privacy_notice_version',
    ];

    // name / email / phone are admin-only: keep them out of any accidental JSON.
    protected $hidden = ['google_sub', 'name', 'email', 'phone'];

    protected function casts(): array
    {
        return [
            'nickname_changed_at' => 'datetime',
            'banned_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'privacy_notice_at' => 'datetime',
        ];
    }

    public function visitors(): HasMany
    {
        return $this->hasMany(Visitor::class);
    }

    public function guestMessages(): HasMany
    {
        return $this->hasMany(GuestMessage::class);
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function hasNickname(): bool
    {
        return filled($this->nickname);
    }
}
