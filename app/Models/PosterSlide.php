<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosterSlide extends Model
{
    protected $fillable = [
        'poster_id',
        'sort',
        'title',
        'badge_text',
        'body',
        'caption',
        'image_path',
        'cta_text',
        'cta_url',
    ];

    public function poster(): BelongsTo
    {
        return $this->belongsTo(Poster::class);
    }
}
