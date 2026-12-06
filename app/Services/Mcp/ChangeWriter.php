<?php

namespace App\Services\Mcp;

use App\Mcp\Support\AuditLogger;
use App\Models\McpAuditLog;
use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tüm MCP yazmalarının TEK çıkış noktası: tek transaction, satır kilidi, "before" doğrulaması,
 * audit log. SİLME YOKTUR: yalnızca whitelist'teki alanlar güncellenir; tek ekleme yolu
 * attach_if_missing ile oluşturulan store_products pivotudur (geri almada silinmez, pasifleşir).
 */
class ChangeWriter
{
    /** model (tablo) => [sınıf, izinli alanlar] */
    private const MODELS = [
        'store_products' => [StoreProduct::class, ['is_active']],
        'store_product_portions' => [StoreProductPortion::class, ['price', 'is_active']],
    ];

    public function __construct(private AuditLogger $audit) {}

    public static function normalize(string $field, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($field) {
            'price' => number_format((float) $value, 2, '.', ''),
            'is_active' => (bool) $value,
            default => $value,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @param  array<string, mixed>  $arguments
     * @param  (Closure(string $batchId): void)|null  $inTransaction  Aynı transaction içinde ek iş (geri almada reverted_at).
     * @return string batch_id
     *
     * @throws ChangeConflictException
     */
    public function commit(User $user, string $tool, string $action, array $arguments, array $changes, ?Closure $inTransaction = null): string
    {
        $max = (int) config('mcp_admin.max_rows_per_call', 200);

        if (count($changes) > $max) {
            throw new ChangeConflictException("Tek çağrıda en fazla {$max} satır değişebilir.");
        }

        $batchId = (string) Str::uuid();

        DB::transaction(function () use ($user, $tool, $action, $arguments, $changes, $inTransaction, $batchId) {
            $logged = [];

            foreach ($changes as $change) {
                $logged[] = $this->applyOne($change);
            }

            if ($inTransaction) {
                $inTransaction($batchId);
            }

            McpAuditLog::create([
                'batch_id' => $batchId,
                'user_id' => $user->id,
                'tool' => $tool,
                'action' => $action,
                'arguments' => AuditLogger::cleanArguments($arguments),
                'changes' => $logged,
            ]);
        });

        return $batchId;
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed> Loga yazılacak (id'si doldurulmuş) değişiklik.
     */
    private function applyOne(array $change): array
    {
        $model = $change['model'] ?? null;
        $field = $change['field'] ?? null;

        if (! isset(self::MODELS[$model]) || ! in_array($field, self::MODELS[$model][1], true)) {
            throw new ChangeConflictException('İzin verilmeyen alan değişikliği reddedildi.');
        }

        [$class] = self::MODELS[$model];

        // Satır oluşturma: yalnızca store_products pivotu, yalnızca aktif olarak.
        if (($change['id'] ?? null) === null) {
            if ($model !== 'store_products' || $field !== 'is_active' || ($change['after'] ?? null) !== true) {
                throw new ChangeConflictException('İzin verilmeyen satır oluşturma reddedildi.');
            }

            $exists = StoreProduct::where('store_id', $change['store_id'])
                ->where('product_id', $change['product_id'])
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new ChangeConflictException('Veri değişti: ürün bu mağazaya bu arada eklenmiş. Yeniden önizleyin.');
            }

            $row = StoreProduct::create([
                'store_id' => $change['store_id'],
                'product_id' => $change['product_id'],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => (int) ($change['sort_order'] ?? 0),
            ]);

            $change['id'] = $row->id;

            return $change;
        }

        $row = $class::query()->lockForUpdate()->find($change['id']);

        if (! $row) {
            throw new ChangeConflictException('Veri değişti: satır artık yok. Yeniden önizleyin.');
        }

        $current = self::normalize($field, $row->{$field});

        if ($current !== self::normalize($field, $change['before'] ?? null)) {
            throw new ChangeConflictException('Veri değişti: bir değer arada başka yerden güncellenmiş. Yeniden önizleyin.');
        }

        $row->{$field} = $change['after'];
        $row->save();

        return $change;
    }
}
