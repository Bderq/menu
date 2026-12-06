<?php

namespace App\Services\Mcp;

/**
 * Bir yazma işleminin "ne olacak" planı. Önizleme bunu gösterir; uygulama aynı planı yeniden
 * hesaplayıp önizlemedeki parmak iziyle birebir eşleşmesini ister (arada veri değiştiyse reddeder).
 *
 * Her değişiklik: model, id, field, before, after (+ store_id/product_id ve gösterim etiketleri).
 * id === null => satır oluşturma (yalnızca store_products pivotu, attach_if_missing).
 */
class ChangePlan
{
    /** @var list<array<string, mixed>> */
    public array $changes = [];

    /** @var list<string> */
    public array $skipped = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @var list<string> Engelleyici hatalar: varsa token verilmez / uygulanmaz. */
    public array $errors = [];

    /** @var list<string> Önizlemede başlıkta gösterilecek serbest notlar (kapsam özeti vb.). */
    public array $notes = [];

    public function addChange(array $change): void
    {
        $this->changes[] = $change;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function isEmpty(): bool
    {
        return $this->changes === [];
    }

    /**
     * Veri değişti mi kontrolü için kararlı parmak izi (etiketler hariç).
     *
     * @return list<array<string, mixed>>
     */
    public function fingerprint(): array
    {
        return array_map(function (array $c) {
            $core = [
                'model' => $c['model'],
                'id' => $c['id'] ?? null,
                'field' => $c['field'],
                'before' => ChangeWriter::normalize($c['field'], $c['before'] ?? null),
                'after' => ChangeWriter::normalize($c['field'], $c['after'] ?? null),
                'store_id' => $c['store_id'] ?? null,
                'product_id' => $c['product_id'] ?? null,
                'sort_order' => $c['sort_order'] ?? null,
            ];
            ksort($core);

            return $core;
        }, $this->changes);
    }
}
