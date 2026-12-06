<?php

namespace App\Services\Mcp;

use App\Models\McpAuditLog;
use App\Models\StoreProduct;
use App\Models\StoreProductPortion;
use App\Models\User;

/**
 * Bir apply batch'ini geri alır. Satırın şu anki değeri batch'in "after"ına eşit değilse o satır
 * ATLANIR (sonradan başkası değiştirmiş). Geri almada da silme yok: attach ile oluşturulan pivot
 * satırı silinmez, pasifleştirilir.
 */
class ChangeRevertService
{
    private const CLASSES = [
        'store_products' => StoreProduct::class,
        'store_product_portions' => StoreProductPortion::class,
    ];

    public function __construct(private ChangeWriter $writer) {}

    public function plan(string $batchId): ChangePlan
    {
        $plan = new ChangePlan;
        $log = $this->findLog($batchId);

        if (! $log) {
            $plan->errors[] = 'Geri alınabilir bir değişiklik batch\'i bulunamadı (yalnızca uygulanmış "apply" batch\'leri geri alınır).';

            return $plan;
        }

        if ($log->reverted_at) {
            $plan->errors[] = 'Bu batch zaten geri alınmış ('.$log->reverted_at->toDateTimeString().').';

            return $plan;
        }

        $plan->notes[] = "Geri alınacak batch: {$batchId} · araç: {$log->tool} · ".$log->created_at->toDateTimeString();

        foreach ((array) $log->changes as $c) {
            $class = self::CLASSES[$c['model'] ?? ''] ?? null;
            $where = trim(($c['product'] ?? '?').' / '.($c['store'] ?? '?').(! empty($c['portion']) && $c['portion'] !== '-' ? ' / '.$c['portion'] : ''));
            $field = $c['field'];

            $row = $class && ! empty($c['id']) ? $class::find($c['id']) : null;
            if (! $row) {
                $plan->skipped[] = "{$where}: satır artık yok, atlandı.";

                continue;
            }

            $current = ChangeWriter::normalize($field, $row->{$field});
            if ($current !== ChangeWriter::normalize($field, $c['after'] ?? null)) {
                $plan->skipped[] = "{$where} ({$field}): değer sonradan değiştirilmiş (şu an ".json_encode($current).'), atlandı.';

                continue;
            }

            // Oluşturulmuş pivot (before=null): silme yok -> pasifleştir.
            $target = ($c['before'] ?? null) === null && $field === 'is_active' ? false : ($c['before'] ?? null);

            $plan->addChange([
                'model' => $c['model'], 'id' => $c['id'], 'field' => $field,
                'before' => $c['after'] ?? null, 'after' => $target,
                'product' => $c['product'] ?? null, 'store' => $c['store'] ?? null, 'portion' => $c['portion'] ?? '-',
                'product_id' => $c['product_id'] ?? null, 'store_id' => $c['store_id'] ?? null,
            ] + (($c['before'] ?? null) === null ? ['note' => 'oluşturulan satır silinmez, pasifleştirilir'] : []));
        }

        if ($plan->isEmpty()) {
            $plan->errors[] = 'Geri alınabilecek satır kalmadı (hepsi sonradan değiştirilmiş ya da yok).';
        }

        return $plan;
    }

    /** @throws ChangeConflictException */
    public function apply(User $user, string $batchId, ChangePlan $plan): string
    {
        return $this->writer->commit(
            $user, 'revert_change', 'revert',
            ['batch_id' => $batchId, 'reverts' => $batchId],
            $plan->changes,
            function (string $newBatchId) use ($batchId) {
                $log = McpAuditLog::where('batch_id', $batchId)->where('action', 'apply')->lockForUpdate()->first();

                if (! $log || $log->reverted_at) {
                    throw new ChangeConflictException('Bu batch bu arada geri alınmış.');
                }

                $log->reverted_at = now();
                $log->save();
            },
        );
    }

    private function findLog(string $batchId): ?McpAuditLog
    {
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $batchId)) {
            return null;
        }

        return McpAuditLog::where('batch_id', $batchId)->where('action', 'apply')->first();
    }
}
