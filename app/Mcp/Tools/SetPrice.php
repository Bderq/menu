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
class SetPrice extends Tool
{
    use TwoStepWrite;

    protected string $name = 'set_price';

    protected string $title = 'Tek ürün fiyatı belirle';

    protected string $description = 'Bir ürünün bir porsiyonunun fiyatını (TL) değiştirir (store_product_portions.price). İKİ ADIMLI: confirmation_token olmadan ÖNİZLEME (yazmaz); kullanıcı açıkça onaylarsa aynı argümanlar + confirmation_token ile uygulanır. store: id, slug ya da "all". Porsiyon yoksa OLUŞTURULMAZ, pasif porsiyonlar atlanır. |değişim| > %50 ise allow_large_change=true gerekir. Aktif kampanyası olan ürünlerde uyarı verir.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Ürün id.')->required(),
            'store' => $schema->string()->description('Mağaza id, slug ya da "all".')->required(),
            'portion' => $schema->string()->description('Porsiyon adı (büyük/küçük harf duyarsız). Varsayılan: "Standart".')->default('Standart'),
            'price' => $schema->number()->description('Yeni fiyat, TL (0 < fiyat ≤ 100000, en çok 2 ondalık).')->required(),
            'allow_large_change' => $schema->boolean()->description('|değişim| > %50 ise true verilmeli.')->default(false),
            'confirmation_token' => $schema->string()->description('Önizlemeden dönen token. Yalnızca kullanıcı açıkça onayladıktan sonra verin.'),
        ];
    }

    public function handle(Request $request, PriceService $service): Response
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'store' => ['required'],
            'portion' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'numeric'],
            'allow_large_change' => ['nullable', 'boolean'],
            'confirmation_token' => ['nullable', 'string', 'max:100'],
        ]);

        $args = [
            'product_id' => (int) $data['product_id'],
            'store' => strtolower(trim((string) (is_array($data['store']) ? ($data['store'][0] ?? '') : $data['store']))),
            'portion' => isset($data['portion']) && trim($data['portion']) !== '' ? trim($data['portion']) : 'Standart',
            'price' => (string) $data['price'],
            'allow_large_change' => filter_var($data['allow_large_change'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        return $this->twoStep($request, $this->name(), $args, fn () => $service->planSet($args));
    }
}
