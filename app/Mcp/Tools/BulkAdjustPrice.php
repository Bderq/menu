<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\TwoStepWrite;
use App\Services\Mcp\PriceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class BulkAdjustPrice extends Tool
{
    use TwoStepWrite;

    protected string $name = 'bulk_adjust_price';

    protected string $title = 'Toplu zam/indirim';

    protected string $description = 'Bir kategorideki veya ürün listesindeki aktif porsiyonların fiyatını toplu değiştirir. mode: percent (ör. 8 = %8 zam, -10 = %10 indirim), amount (±TL), set (sabit fiyat; portion zorunlu). İKİ ADIMLI: confirmation_token olmadan ÖNİZLEME (yazmaz); kullanıcı açıkça onaylarsa aynı argümanlar + confirmation_token ile uygulanır. store verilmezse TÜM mağazalar etkilenir (önizlemede yazar). En az category_id veya product_ids gerekir. Pasif porsiyonlar atlanır, silme yok, en çok 200 satır.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'category_id' => $schema->integer()->description('Kategori id (alt kategorilerdeki ürünler dahil).'),
            'product_ids' => $schema->array()->items($schema->integer())->description('Ürün id listesi.'),
            'store' => $schema->string()->description('Mağaza id, slug ya da "all". Verilmezse tüm mağazalar.'),
            'mode' => $schema->string()->enum(['percent', 'amount', 'set'])->description('percent | amount | set')->required(),
            'value' => $schema->number()->description('percent için yüzde, amount için TL farkı, set için yeni fiyat.')->required(),
            'rounding' => $schema->number()->enum([0.5, 1, 5, 10])->description('Sonucu bu adıma yuvarla (0.5, 1, 5, 10).'),
            'portion' => $schema->string()->description('Yalnız bu adlı porsiyon. Verilmezse tüm aktif porsiyonlar (set modunda zorunlu).'),
            'allow_large_change' => $schema->boolean()->description('|değişim| > %50 olan satırlar için true verilmeli.')->default(false),
            'confirmation_token' => $schema->string()->description('Önizlemeden dönen token. Yalnızca kullanıcı açıkça onayladıktan sonra verin.'),
        ];
    }

    public function handle(Request $request, PriceService $service): Response
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'min:1'],
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'min:1'],
            'store' => ['nullable'],
            'mode' => ['required', 'in:percent,amount,set'],
            'value' => ['required', 'numeric'],
            'rounding' => ['nullable', 'numeric'],
            'portion' => ['nullable', 'string', 'max:100'],
            'allow_large_change' => ['nullable', 'boolean'],
            'confirmation_token' => ['nullable', 'string', 'max:100'],
        ]);

        $store = $data['store'] ?? null;
        $store = is_array($store) ? ($store[0] ?? null) : $store;

        $args = array_filter([
            'category_id' => ! empty($data['category_id']) ? (int) $data['category_id'] : null,
            'product_ids' => ! empty($data['product_ids']) ? array_values(array_map('intval', $data['product_ids'])) : null,
            'store' => $store !== null && trim((string) $store) !== '' ? strtolower(trim((string) $store)) : null,
            'mode' => $data['mode'],
            'value' => (string) $data['value'],
            'rounding' => isset($data['rounding']) && $data['rounding'] !== '' ? (string) (float) $data['rounding'] : null,
            'portion' => isset($data['portion']) && trim($data['portion']) !== '' ? trim($data['portion']) : null,
            'allow_large_change' => filter_var($data['allow_large_change'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], fn ($v) => $v !== null);

        return $this->twoStep($request, $this->name(), $args, fn () => $service->planBulk($args));
    }
}
