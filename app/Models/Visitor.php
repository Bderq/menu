<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Visitor extends Model
{
    /** @use HasFactory<\Database\Factories\VisitorFactory> */
    use HasFactory;

    protected $guarded = [];

    public function visits()
    {
        return $this->hasMany(Visit::class);
    }

    public function votes()
    {
        return $this->hasMany(Vote::class);
    }

    /** The member logged in on this device, if any. */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }
}
