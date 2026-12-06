<?php

namespace App\Mcp\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Önizleme -> uygulama onay token'ları. Cache'te `mcp_confirm:{user_id}:{token}` altında saklanır;
 * içerik = araç adı + kanonik argüman hash'i + önizlemedeki değişiklik parmak izi. TTL config'ten,
 * tek kullanımlıktır.
 */
class ConfirmationStore
{
    public const OK = 'ok';

    public const INVALID = 'invalid';   // yok / süresi dolmuş / zaten kullanılmış / başka kullanıcının

    public const MISMATCH = 'mismatch'; // başka araç ya da argümanlar değişmiş

    public static function ensurePersistentDriver(): ?string
    {
        $store = config('cache.default');
        $driver = config("cache.stores.{$store}.driver");

        if ($driver === 'array' && ! app()->runningUnitTests()) {
            return 'Cache sürücüsü "array" (kalıcı değil): onay token\'ları istekler arasında saklanamaz. CACHE_STORE=database/redis/file yapın.';
        }

        return null;
    }

    public static function canonicalHash(string $tool, array $arguments): string
    {
        unset($arguments['confirmation_token']);
        $arguments = self::canonicalize($arguments);

        return hash('sha256', $tool.'|'.json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(fn ($v) => self::canonicalize($v), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * @param  list<array<string, mixed>>  $fingerprint
     */
    public function issue(int $userId, string $tool, array $arguments, array $fingerprint): string
    {
        $token = Str::random(40);

        Cache::put(
            $this->key($userId, $token),
            ['tool' => $tool, 'hash' => self::canonicalHash($tool, $arguments), 'fingerprint' => $fingerprint],
            now()->addMinutes((int) config('mcp_admin.confirmation_ttl_minutes', 10)),
        );

        return $token;
    }

    /**
     * Token'ı doğrular. Geçerliyse TÜKETİR (tek kullanımlık) ve önizleme parmak izini döndürür.
     * Argüman uyuşmazlığında token tüketilmez ama uygulama reddedilir.
     *
     * @return array{status: string, fingerprint?: list<array<string, mixed>>}
     */
    public function redeem(int $userId, string $tool, array $arguments, string $token): array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return ['status' => self::INVALID];
        }

        $data = Cache::get($this->key($userId, $token));

        if (! is_array($data)) {
            return ['status' => self::INVALID];
        }

        if ($data['tool'] !== $tool || ! hash_equals($data['hash'], self::canonicalHash($tool, $arguments))) {
            return ['status' => self::MISMATCH];
        }

        Cache::forget($this->key($userId, $token));

        return ['status' => self::OK, 'fingerprint' => $data['fingerprint']];
    }

    private function key(int $userId, string $token): string
    {
        return "mcp_confirm:{$userId}:{$token}";
    }
}
