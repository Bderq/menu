<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\BulkAdjustPrice;
use App\Mcp\Tools\GetProduct;
use App\Mcp\Tools\ListCategories;
use App\Mcp\Tools\ListInactiveProducts;
use App\Mcp\Tools\ListRecentChanges;
use App\Mcp\Tools\ListStores;
use App\Mcp\Tools\RevertChange;
use App\Mcp\Tools\SearchProducts;
use App\Mcp\Tools\SetPrice;
use App\Mcp\Tools\SetProductStatus;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('QR Menü Yönetici')]
#[Version('0.1.0')]
#[Instructions(<<<'TXT'
Bu sunucu QR menü yöneticisi içindir: ürün/kategori/mağaza sorgulama, fiyat değiştirme ve ürünü pasife/aktife alma. Fiyatlar TL'dir. Kişisel veri (üye bilgisi) bu sunucudan erişilemez.

KURALLAR
- Yazma araçları (set_product_status, set_price, bulk_adjust_price, revert_change) İKİ ADIMLIDIR. Önce confirmation_token OLMADAN çağırıp ÖNİZLEMEYİ kullanıcıya tablo olarak gösterin. Kullanıcı değişikliği AÇIKÇA onaylamadan confirmation_token ile ikinci çağrıyı ASLA yapmayın. İkinci çağrıda argümanlar önizlemedekiyle birebir aynı olmalı.
- Önizlemedeki UYARILARI (özellikle kampanya ve fiyatsız aktifleştirme) kullanıcıya açıkça söyleyin.
- Silme YOKTUR. "Kaldır/sil" denirse ürünü pasife almayı (is_active=false) önerin; porsiyon/ürün silme Filament panelinden yapılır.
- Menüde ürünün görünürlüğünü mağaza bağlantısı (pivot) belirler; "pasife al" = mağaza bazında pasif. Hangi mağaza olduğu belirsizse sorun.
- Her uygulanan değişikliğin batch_id'si vardır; "geri al" için revert_change kullanın (list_recent_changes ile bulunur).
- Belirsiz ürün/porsiyon/mağaza adında tahmin etmeyin; önce search_products / list_stores ile doğrulayın.
TXT)]
class AdminServer extends Server
{
    protected array $tools = [
        SearchProducts::class,
        GetProduct::class,
        ListCategories::class,
        ListStores::class,
        ListInactiveProducts::class,
        ListRecentChanges::class,
        SetProductStatus::class,
        SetPrice::class,
        BulkAdjustPrice::class,
        RevertChange::class,
    ];
}
