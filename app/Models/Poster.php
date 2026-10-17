<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poster extends Model
{
    use HasFactory;

    public const TYPE_WELCOME = 'welcome';
    public const TYPE_STORY = 'story';
    public const TYPE_SNAPSHOT = 'snapshot';
    public const TYPE_PHOTO = 'photo';

    public const TYPES = [self::TYPE_WELCOME, self::TYPE_STORY, self::TYPE_SNAPSHOT, self::TYPE_PHOTO];

    public const FREQUENCY_ALWAYS = 'always';
    public const FREQUENCY_HOURLY = 'hourly';
    public const FREQUENCY_DAILY = 'daily';
    public const FREQUENCY_WEEKLY = 'weekly';
    public const FREQUENCY_MONTHLY = 'monthly';

    public const FREQUENCIES = [
        self::FREQUENCY_ALWAYS,
        self::FREQUENCY_HOURLY,
        self::FREQUENCY_DAILY,
        self::FREQUENCY_WEEKLY,
        self::FREQUENCY_MONTHLY,
    ];

    protected $fillable = [
        'type',
        'frequency',
        'title',
        'color_scheme',
        'priority',
        'is_active',
        'starts_at',
        'ends_at',
        'schedule_days',
        'schedule_from',
        'schedule_to',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'schedule_days' => 'array',
    ];

    public function slides(): HasMany
    {
        return $this->hasMany(PosterSlide::class)->orderBy('sort');
    }

    /** Stores this poster is limited to; none means every store. */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'poster_store')->withTimestamps();
    }

    public const WEEKDAYS = [
        1 => 'Pazartesi',
        2 => 'Salı',
        3 => 'Çarşamba',
        4 => 'Perşembe',
        5 => 'Cuma',
        6 => 'Cumartesi',
        7 => 'Pazar',
    ];

    private const WEEKDAYS_SHORT = [1 => 'Pzt', 2 => 'Sal', 3 => 'Çar', 4 => 'Per', 5 => 'Cum', 6 => 'Cmt', 7 => 'Paz'];

    /** @return list<int> ISO weekdays; empty means every day. */
    public function scheduleWeekdays(): array
    {
        return array_values(array_unique(array_map('intval', $this->schedule_days ?? [])));
    }

    /** [from, to] as 'H:i', or null when there is no usable daily window (unset, half-set, or from == to). */
    public function scheduleWindow(): ?array
    {
        $from = $this->schedule_from ? substr($this->schedule_from, 0, 5) : null;
        $to = $this->schedule_to ? substr($this->schedule_to, 0, 5) : null;

        return ($from && $to && $from !== $to) ? [$from, $to] : null;
    }

    /**
     * Does the weekly schedule allow showing at $at (app timezone)? A window that
     * crosses midnight (22:00–02:00) belongs to the day it starts on, so
     * "Friday 22:00–02:00" still holds at 01:00 on Saturday.
     */
    public function isScheduledAt(?CarbonInterface $at = null): bool
    {
        $at ??= now();
        $days = $this->scheduleWeekdays();
        $dayAllowed = fn (int $isoDay): bool => $days === [] || in_array($isoDay, $days, true);

        $window = $this->scheduleWindow();
        if ($window === null) {
            return $dayAllowed($at->dayOfWeekIso);
        }

        [$from, $to] = $window;
        $time = $at->format('H:i');

        if ($from < $to) {
            return $dayAllowed($at->dayOfWeekIso) && $time >= $from && $time < $to;
        }

        if ($time >= $from) {
            return $dayAllowed($at->dayOfWeekIso);
        }

        return $time < $to && $dayAllowed($at->copy()->subDay()->dayOfWeekIso);
    }

    /** Short human summary for the admin list, e.g. "Cum, Cmt · 22:00–02:00". */
    public function scheduleSummary(): string
    {
        $days = $this->scheduleWeekdays();
        $dayText = ($days === [] || count($days) === 7)
            ? 'Her gün'
            : implode(', ', array_map(fn ($d) => self::WEEKDAYS_SHORT[$d] ?? $d, $days));

        $window = $this->scheduleWindow();

        return $window ? $dayText.' · '.$window[0].'–'.$window[1] : $dayText;
    }

    /**
     * Get the currently active poster with the highest priority. With a $store,
     * only posters for that store (or for all stores) qualify.
     */
    public static function getActive(?Store $store = null): ?self
    {
        return static::query()
            ->when($store, fn ($q) => $q->where(fn ($q) => $q
                ->whereDoesntHave('stores')
                ->orWhereHas('stores', fn ($q) => $q->whereKey($store->getKey()))))
            ->whereHas('slides')
            ->with('slides')
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByDesc('priority')
            ->get()
            ->first(fn (self $poster) => $poster->isScheduledAt());
    }
}
