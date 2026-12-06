<?php

namespace App\Services;

use App\Models\Store;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Short per-store cache of the formatted public menu (the same array for every guest).
 *
 * Guest-specific data (likes, visit counts, member) is NOT in it and stays outside the cache.
 * Invalidation: every save/delete of a model the menu is built from bumps a global version key
 * (see AppServiceProvider), which makes all cached menus unreachable at once. Writes that skip
 * model events (pivot sync(), DB::table(), mass update()) are covered by the short TTL.
 * Campaign schedules are time dependent, so the TTL also bounds how late a campaign appears or ends.
 */
class MenuCache
{
    private const VERSION_KEY = 'menu_data_version';

    public static function ttl(): int
    {
        return max(0, (int) config('menu_cache.ttl', 30));
    }

    /** @return array<string, mixed> */
    public static function remember(Store $store, Closure $build): array
    {
        $ttl = self::ttl();

        if ($ttl === 0) {
            return $build();
        }

        return Cache::remember('menu_data:'.$store->id.':'.self::version(), $ttl, $build);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (string) microtime(true));
    }

    private static function version(): string
    {
        return (string) Cache::get(self::VERSION_KEY, '0');
    }
}
