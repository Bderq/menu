<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\TwoStepWrite;
use App\Services\Mcp\ProductStatusService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class SetProductStatus extends Tool
{
    use TwoStepWrite;

    protected string $name = 'set_product_status';

    protected string $title = 'Ürünü aktif/pasif yap';

    protected string $description = 'Ürünleri mağaza bazında menüde aktif/pasif yapar (store_products.is_active). İKİ ADIMLI: confirmation_token olmadan ÖNİZLEME döner (yazmaz); kullanıcı açıkça onaylarsa aynı argümanlar + confirmation_token ile uygulanır. Silme YOKTUR. Ürün seçimi: product_ids VEYA category_id. Mağaza: id/slug listesi ya da ["all"] (ürünün bağlı olduğu tüm mağazalar). portion verilirse yalnız o porsiyonun aktifliği değişir. Pivot yoksa oluşturulmaz (yalnızca attach_if_missing=true ve aktif porsiyon fiyatı varsa).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_ids' => $schema->array()->items($schema->integer())->description('Ürün id listesi (category_id ile birlikte verilmez).'),
            'category_id' => $schema->integer()->description('Kategori id (alt kategorilerdeki tüm ürünler). product_ids ile birlikte verilmez.'),
            'stores' => $schema->array()->items($schema->string())->description('Mağaza id veya slug listesi; ["all"] = ürünün bağlı olduğu tüm mağazalar.')->required(),
            'active' => $schema->boolean()->description('true = aktif, false = pasif.')->required(),
            'portion' => $schema->string()->description('Verilirse yalnız bu porsiyonun (ör. "Büyük") aktifliği değişir; ürün pivotuna dokunulmaz.'),
            'attach_if_missing' => $schema->boolean()->description('Aktifleştirmede ürün mağazada yoksa ekle (ürünün o mağazada aktif porsiyon fiyatı olmalı). "all" ile kullanılamaz.')->default(false),
            'confirmation_token' => $schema->string()->description('Önizlemeden dönen token. Yalnızca kullanıcı açıkça onayladıktan sonra verin.'),
        ];
    }

    public function handle(Request $request, ProductStatusService $service): Response
    {
        $data = $request->validate([
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'stores' => ['required'],
            'active' => ['required', 'boolean'],
            'portion' => ['nullable', 'string', 'max:100'],
            'attach_if_missing' => ['nullable', 'boolean'],
            'confirmation_token' => ['nullable', 'string', 'max:100'],
        ]);

        $stores = $data['stores'];
        $stores = is_array($stores) ? array_values(array_map(fn ($s) => strtolower(trim((string) $s)), $stores)) : [strtolower(trim((string) $stores))];

        $args = array_filter([
            'product_ids' => ! empty($data['product_ids']) ? array_values(array_map('intval', $data['product_ids'])) : null,
            'category_id' => ! empty($data['category_id']) ? (int) $data['category_id'] : null,
            'stores' => $stores,
            'active' => filter_var($data['active'], FILTER_VALIDATE_BOOLEAN),
            'portion' => isset($data['portion']) && trim($data['portion']) !== '' ? trim($data['portion']) : null,
            'attach_if_missing' => filter_var($data['attach_if_missing'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], fn ($v) => $v !== null);

        return $this->twoStep($request, $this->name(), $args, fn () => $service->plan($args));
    }
}
