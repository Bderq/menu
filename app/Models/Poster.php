<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poster extends Model
{
    use HasFactory;

    public const TYPE_WELCOME = 'welcome';
    public const TYPE_STORY = 'story';
    public const TYPE_SNAPSHOT = 'snapshot';

    public const TYPES = [self::TYPE_WELCOME, self::TYPE_STORY, self::TYPE_SNAPSHOT];

    protected $fillable = [
        'type',
        'title',
        'subtitle',
        'body',
        'image_path',
        'badge_text',
        'cta_text',
        'cta_url',
        'color_scheme',
        'priority',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function slides(): HasMany
    {
        return $this->hasMany(PosterSlide::class)->orderBy('sort');
    }

    /**
     * Get the currently active poster with the highest priority.
     */
    public static function getActive(): ?self
    {
        return static::query()
            ->whereHas('slides')
            ->with('slides')
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByDesc('priority')
            ->first();
    }
}
