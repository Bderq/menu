# Plan: Admin MCP Server (Yönetici için AI ile panel yönetimi)

## Amaç
Yöneticiler Filament paneline girmeden, Claude üzerinden menüyü yönetebilsin:
**fiyat değiştirme, ürünü pasife/aktife çekme, ürün/kategori/mağaza sorgulama.**
Sadece yöneticiler kullanacak (rol ayrımı yok). Sunucu zaten HTTPS.

## Kararlar (kullanıcıyla netleşti)
1. Server, Laravel içine gömülü: resmi `laravel/mcp` paketi. Ayrı servis/tarayıcı botu YOK.
2. Yalnızca yöneticiler; tek "admin" yetkisi. Yine de **audit log** ve **iki adımlı onay** zorunlu.
3. İlk sürüm kapsamı: fiyat (tekli + toplu), pasif/aktif, okuma/arama araçları.
4. Ham SQL / "her tabloya yaz" aracı YOK. Her araç dar ve amaca yönelik.
5. Üye e-postası/kişisel veri araçlarla açılmaz.

## ⚠️ Güvenlik çerçevesi (bu makine CANLI sunucu)
Notlara göre bu projede ayrı deploy yok; çalışma ağacı doğrudan canlıda servis ediliyor.
- `php artisan migrate` ASLA çalıştırılmaz (migration dosyası yazılır, kullanıcı çalıştırır).
- Testler gerçek DB'ye dokunmamalı. Aşama 0'da `phpunit.xml` / `.env.testing` doğrulanır;
  testler izole DB (sqlite `:memory:` vb.) kullanmıyorsa DUR ve kullanıcıya bildir.
- MCP route'u bir **feature flag** arkasında: `config('mcp_admin.enabled')`
  (`MCP_ADMIN_ENABLED`, varsayılan `false`). Flag kapalıyken route kayıtlı olmaz → kod canlıda
  olsa bile endpoint kapalı.
- Çalışma ağacında başkalarının commitlenmemiş değişiklikleri var (dart bakım modu vb.):
  `StoreForm.php`, `DartController.php`, `DartMatchController.php`, `MenuController.php`,
  `MenuInteractionDrawer.jsx`, `Dart/Index.jsx`, `Menu/Index.jsx`, `routes/web.php` ve
  untracked dart dosyaları. **Bunlara dokunma, geri alma, stage etme.**
  `routes/web.php`'ye hiç dokunma (MCP route'ları `routes/ai.php`'de).
- Commit/push YAPMA. Branch: `feature/admin-mcp` (`git switch -c`, mevcut kirli ağaç olduğu gibi taşınır).

## Mevcut sistem bulguları (kodda doğrulandı)
- `products`: `is_active` (global, bool), `category_id`, `name`, `sort_order`… **Fiyat sütunu yok.**
- **Fiyat** `store_product_portions` tablosunda: `store_id, product_id, name, price decimal(10,2),
  is_active, sort_order`. Bir ürünün mağaza başına birden çok porsiyonu olabilir ("Standart", "Büyük"…).
- `store_products` (pivot): `store_id, product_id, is_active, is_featured, sort_order,
  custom_name/description/image_path`. Ürünün **bir mağazada görünürlüğü** burada.
- Public menü (`app/Services/MenuService.php`): ürün mağazada görünür ⇔ pivot `is_active = true`;
  porsiyon görünür ⇔ portion `is_active = true`. **Global `products.is_active`'in menüde
  filtrelendiği görülmedi** → Aşama 0'da doğrula (aşağıya bak).
- Filament `BulkPricing` sayfası: hücreyi boşaltmak porsiyonu **siler** (= "pasif"). MCP'de bunu
  YAPMAYACAĞIZ; silme yok, pasifleştirme `is_active=false` ile yapılır (geri alınabilir).
- `MenuService` kampanya fiyatını (`price_override`, `value`, `tiers`) etiketin üstüne uygular.
  Fiyat önizlemesinde ürünün aktif kampanyası varsa uyarı gösterilecek.
- Kategori: iki seviyeli (ana kategori → grup → ürünler), `CategoryType` enum'u var.
- `User::canAccessPanel()` herkese `true` döndürüyor → "panel girişi" yönetici kanıtı DEĞİL;
  MCP kendi allowlist'ini kullanacak.
- Sanctum/`laravel/mcp` kurulu değil, `routes/api.php` yok; `web.php` içinde zaten `/api/{slug}/...`
  rotaları var → `php artisan install:api` ÇALIŞTIRMA (prefix çakışması riski).

## Mimari

```
app/Mcp/
  Servers/AdminServer.php          # tool listesi + server talimatı (Türkçe)
  Tools/…                          # bkz. Araç listesi
  Support/ConfirmationStore.php    # önizleme → onay token'ı
  Support/AuditLogger.php          # audit kayıtları
app/Services/Mcp/
  ProductStatusService.php         # aktif/pasif iş mantığı (preview + apply)
  PriceService.php                 # fiyat iş mantığı (preview + apply)
  ChangeRevertService.php          # geri alma
app/Models/McpAuditLog.php
config/mcp_admin.php               # enabled, allowed_emails, token_ttl, limits
routes/ai.php                      # Mcp::web('/mcp/admin', AdminServer::class)->middleware(...)
database/migrations/…_create_mcp_audit_logs_table.php
tests/Feature/Mcp/…
```
İş mantığı `app/Services/` altında (proje kuralı: controller/tool ince kalır). Araçlar yalnızca
doğrulama + servis çağrısı + çıktıyı biçimlendirme yapar.

### Kimlik doğrulama
- Laravel Sanctum, **manuel kurulum** (`install:api` YOK): `composer require laravel/sanctum`,
  `personal_access_tokens` migration'ını yayınla (ÇALIŞTIRMA), `User`'a `HasApiTokens` ekle.
- Token yalnızca artisan komutuyla üretilir: `php artisan mcp:token {email}` → ability `mcp:admin`,
  düz token bir kez gösterilir. `php artisan mcp:revoke {email}` tüm MCP token'larını siler.
- Route middleware: `auth:sanctum` + özel `EnsureMcpAdmin` (ability `mcp:admin` VE e-posta
  `config('mcp_admin.allowed_emails')` listesinde — `MCP_ADMIN_EMAILS` env, virgüllü).
- Rate limit: `throttle:60,1` token başına.
- **Bilinen sınırlama (kullanıcıya raporla):** Bearer-header token Claude Code gibi özel header
  destekleyen istemcilerde çalışır. claude.ai / mobil "custom connector" OAuth ister. Faz 2:
  `laravel/passport` ile OAuth (laravel/mcp'nin `Mcp::oauthRoutes()` desteği). Bu fazda yapılmaz;
  sadece config/README'de not düşülür.

### İki adımlı onay (preview → apply)
Her yazma aracı iki mod destekler:
1. `confirmation_token` YOK → **önizleme**: hiçbir şey yazılmaz. Dönen çıktı: Markdown tablo
   (ürün, mağaza, porsiyon, eski → yeni, uyarılar) + `confirmation_token` + "X dk geçerli".
2. `confirmation_token` VAR → aynı argümanlarla **uygula**.
- Token: rastgele 40 karakter; `Cache`'te (`mcp_confirm:{user_id}:{token}`) saklanır; içerik =
  araç adı + argümanların kanonik JSON hash'i + önizlemedeki "before" anlık görüntüsü.
  TTL 10 dk, tek kullanımlık. Cache sürücüsü `array` ise (kalıcı değil) DB cache'e düşmeden önce
  Aşama 0'da kontrol et; kalıcı olmayan sürücüde uyar.
- Uygulama anında "before" değerleri önizlemedekiyle farklıysa (arada biri Filament'ten değiştirdi)
  → **reddet**, "veri değişti, yeniden önizle" de.
- Salt-okuma araçlarında onay yok.

### Audit log (`mcp_audit_logs`)
Sütunlar: `id, batch_id (uuid), user_id, tool, action ('preview'|'apply'|'revert'), arguments json,
changes json (satır başına {model, id, field, before, after}), reverted_at nullable, created_at`.
- Her `apply` ve `revert` tek `batch_id` altında, tek DB transaction içinde yazılır
  (değişiklik + log birlikte commit olur ya da hiç).
- Önizlemeler de loglanır (action=preview) ama `changes` boş kalır.

### Geri alma
- `revert_change(batch_id)` iki adımlı. Önizleme: batch'in tersine çevrilecek değişiklikleri.
- Çakışma kontrolü: satırın şu anki değeri batch'in "after"ına eşit değilse o satırı ATLA ve raporla.
- Zaten geri alınmış batch'e (`reverted_at` dolu) tekrar izin verme.
- `list_recent_changes(limit)` ile son batch'ler görünür (kim, ne zaman, kaç satır, geri alındı mı).

## Araç listesi (ilk sürüm)

Tüm araç adları İngilizce snake_case, açıklamalar ve çıktı mesajları Türkçe. Fiyatlar TL.

### Okuma (onaysız)
| Araç | Girdi | Çıktı |
|---|---|---|
| `search_products` | `query?`, `category_id?`, `store?` (id/slug), `status?` (active/inactive/all), `limit≤50` | ürün, kategori, mağaza başına durum + porsiyon/fiyat özeti |
| `get_product` | `product_id` | tüm mağazalardaki pivot durumu, porsiyonlar+fiyatlar, alerjen/diyet, aktif kampanya var mı |
| `list_categories` | – | ağaç (ana → grup), ürün sayıları |
| `list_stores` | – | id, ad, slug, aktif ürün sayısı |
| `list_inactive_products` | `store?` | pasif ürünler (mağaza bazlı) |
| `list_recent_changes` | `limit≤30` | audit özeti |

### Yazma (iki adımlı)
| Araç | Girdi | Not |
|---|---|---|
| `set_product_status` | `product_ids[]` VEYA `category_id`, `stores[]` (id/slug) VEYA `"all"`, `active` bool, `portion?` | pasif/aktif; aşağıdaki kurallara bak |
| `set_price` | `product_id`, `store` (id/slug/`"all"`), `portion?` (varsayılan "Standart"), `price` | tek ürün fiyatı |
| `bulk_adjust_price` | filtre (`category_id?`, `product_ids?`, `store?`), `mode` (percent/amount/set), `value`, `rounding?` (0.5/1/5/10), `portion?` | toplu zam/indirim |
| `revert_change` | `batch_id` | geri alma |

### `set_product_status` kuralları
- **Etkili durum = mağaza pivotu (`store_products.is_active`)**; menüde görünürlüğü bu belirler.
- `stores` verilmişse yalnızca o mağazaların pivotu; `"all"` ise ürünün bağlı olduğu tüm mağazalar.
- `portion` verilmişse yalnız o porsiyonun `store_product_portions.is_active` değeri değişir
  (ürün pivotu dokunulmaz). Verilmemişse pivot değişir; porsiyonlara dokunulmaz.
- **Pasifleştirmede asla silme yok.** Pivot satırı yoksa pasifleştirilecek bir şey yoktur → "bu
  mağazada zaten yok" diye raporla.
- **Aktifleştirmede** pivot yoksa **oluşturma** (yanlışlıkla yeni mağazaya ürün eklenmesin) —
  raporla; yalnızca `attach_if_missing=true` verilirse ve ürünün o mağazada en az bir **aktif
  porsiyon fiyatı** varsa oluştur.
- Aktifleştirmede ürünün o mağazada hiç aktif porsiyonu/fiyatı yoksa **uyar** ("menüde fiyatsız
  görünür/boş kalır"); uygulamaya izin ver ama önizlemede kırmızı uyarı olsun.
- **Global `products.is_active`:** Aşama 0 bulgusuna göre:
  - Menü bunu filtreliyorsa → `scope: "global"` seçeneğiyle ayrıca ele alınır.
  - Filtrelemiyorsa → araç global bayrağı DEĞİŞTİRMEZ; `"all"` = tüm mağaza pivotları. Bulguyu
    plan raporunda belirt ve (opsiyonel) global bayrağın da eşzamanlı güncellenmesini öner,
    ama kendi kararınla davranışı değiştirme.
- Üst sınır: tek çağrıda en fazla **200** satır değişikliği (config'ten). Aşarsa reddet, daralt de.

### `set_price` / `bulk_adjust_price` kuralları
- Fiyat yalnızca `store_product_portions.price` üzerinde değişir. Satır yoksa **oluşturma**
  (silmeyi/eklemeyi Filament'e bırak) → "porsiyon bulunamadı" raporla. Tek istisna: yok.
- Doğrulama: `price > 0`, `≤ 100000`, en çok 2 ondalık. Yuvarlama `rounding` adımına göre.
- Büyük değişim koruması: |değişim| > %50 ise `allow_large_change=true` gerekir.
- Porsiyon adı eşleşmesi büyük/küçük harf duyarsız ve baş/son boşluk toleranslı; birden çok eşleşme
  veya hiç eşleşme yoksa açık hata.
- Önizlemede: eski → yeni fiyat, yüzde fark, **aktif kampanyası olan ürünler için uyarı**
  (kampanya fiyatı bu değişiklikle otomatik güncellenmez), toplam etkilenen satır sayısı.
- `bulk_adjust_price`'ta `store` verilmezse tüm mağazalar (açıkça önizlemede yazılsın).
- Yalnızca **aktif** porsiyonlar etkilenir; pasifler atlanır ve sayısı raporlanır.

## Aşamalar

### Aşama 0 — Ön kontroller (kod yazmadan, bulguları rapora yaz)
- [x] 0.1 `phpunit.xml` / `.env.testing`: testler izole DB kullanıyor mu? Kullanmıyorsa DUR.
- [x] 0.2 `composer show laravel/mcp laravel/sanctum` → kurulu değil; `composer require --dry-run`
      ile Laravel 12 / PHP 8.3 uyumluluğunu doğrula. `laravel/mcp`'nin güncel API'sini
      (Server/Tool sınıfları, `Mcp::web`, şema tanımı) `vendor/` içinden OKUYARAK öğren —
      hafızadan yazma.
- [x] 0.3 `MenuService` + `MenuController`: global `products.is_active` filtre var mı? Menü
      cache'li mi (`Cache::`, `remember`)? Varsa fiyat/durum değişiminden sonra hangi anahtar
      temizlenmeli?
- [x] 0.4 Cache sürücüsü (`config/cache.php`, `.env` değerini AÇIK YAZMA; yalnızca sürücü adı).
- [x] 0.5 Mevcut testlerin taban durumu: `php artisan test` çalıştır, hangi testler HEAD'de zaten
      kırık (bilinen: `ProductCreateTest`) not et. Sonradan aynı testler dışında yeni kırık olmamalı.

### Aşama 1 — Altyapı
- [x] 1.1 Branch `feature/admin-mcp`.
- [x] 1.2 `composer require laravel/mcp laravel/sanctum`; Sanctum migration'ını yayınla (çalıştırma);
      `User`'a `HasApiTokens`. `install:api` YOK.
- [x] 1.3 `config/mcp_admin.php` (`enabled`, `allowed_emails`, `confirmation_ttl_minutes=10`,
      `max_rows_per_call=200`, `large_change_percent=50`).
- [x] 1.4 Migration `create_mcp_audit_logs_table` + `McpAuditLog` modeli. (Çalıştırma.)
- [x] 1.5 `routes/ai.php` + feature flag + middleware (`auth:sanctum`, `EnsureMcpAdmin`, throttle).
      `bootstrap/app.php` / `AppServiceProvider` değişikliği gerekiyorsa minimum ve diff'i raporla.
- [x] 1.6 `mcp:token` ve `mcp:revoke` komutları.

### Aşama 2 — Çekirdek
- [x] 2.1 `ConfirmationStore`, `AuditLogger`.
- [x] 2.2 Servisler: `ProductStatusService`, `PriceService`, `ChangeRevertService`
      (her biri `preview()` ve `apply()`; apply tek transaction + audit).
- [x] 2.3 Menü cache'i varsa apply sonrası ilgili anahtarları temizle.

### Aşama 3 — Araçlar
- [x] 3.1 Okuma araçları (6 adet).
- [x] 3.2 `set_product_status`.
- [x] 3.3 `set_price`, `bulk_adjust_price`.
- [x] 3.4 `revert_change`.
- [x] 3.5 `AdminServer`: Türkçe sunucu talimatı ("yazma araçlarında önce önizleme göster, kullanıcı
      açıkça onaylamadan confirmation_token ile ikinci çağrıyı yapma; silme yok").

### Aşama 4 — Testler (`tests/Feature/Mcp/`)
Her biri izole DB'de (RefreshDatabase). En az:
- [x] 4.1 Auth: token yok → 401; token var ama allowlist dışı → 403; flag kapalı → 404.
- [x] 4.2 Önizleme hiçbir şey yazmaz (DB aynı kalır).
- [x] 4.3 Token tek kullanımlık, süresi dolunca/argüman değişince reddedilir.
- [x] 4.4 Önizleme ile uygulama arası veri değişirse reddedilir.
- [x] 4.5 `set_product_status`: pasif/aktif (mağaza bazlı, "all", porsiyon bazlı), pivot yokken
      oluşturmama, `attach_if_missing`, 200 satır sınırı, fiyatsız aktifleştirme uyarısı.
- [x] 4.6 `set_price`: normal, bulunamayan porsiyon, geçersiz fiyat, >%50 koruması, kampanya uyarısı.
- [x] 4.7 `bulk_adjust_price`: percent/amount/set, yuvarlama, pasif porsiyonları atlama, atomiklik.
- [x] 4.8 Audit: apply/revert kayıtları, `batch_id`; `revert_change` normal + çakışmada atlama +
      çift geri almayı engelleme.
- [x] 4.9 Okuma araçları temel sonuçlar ve `limit` sınırı.
- [x] 4.10 Hiçbir araç hiçbir tabloda DELETE yapmaz (yazma testlerinde satır sayıları korunur).
- [x] 4.11 Tam paket: yeni kırık yok (Aşama 0.5 taban durumuyla karşılaştır).

### Aşama 5 — Doğrulama ve teslim
- [x] 5.1 `vendor/bin/pint --dirty` (yalnızca kendi dosyaların; başkalarının dosyalarını biçimlendirme).
- [x] 5.2 Uçtan uca duman testi: flag'i test ortamında açıp MCP endpoint'ine JSON-RPC
      `initialize` + `tools/list` isteği (canlı DB'ye yazan çağrı YOK; yalnızca testte).
- [x] 5.3 `docs/PLAN-admin-mcp.md` içindeki onay kutularını güncelle.
- [x] 5.4 `.memento/3_Sessions/decisions.md`'ye kısa kayıt ekle (tarih, karar özeti, flag adı).
- [x] 5.5 Kullanıcıya **canlıya alma adımlarını** yaz (sen ÇALIŞTIRMA):
      `php artisan migrate`, `.env`'e `MCP_ADMIN_ENABLED=true` + `MCP_ADMIN_EMAILS=…`,
      `php artisan config:cache && route:cache`, `php artisan mcp:token <email>`,
      Claude Code'a ekleme komutu (`claude mcp add --transport http … --header "Authorization: Bearer …"`).

## Kapsam dışı (Faz 2+)
- OAuth (Passport) → claude.ai/mobil connector.
- Kampanya, poster, anket, mağaza ayarları (bakım modu vb.), ürün oluşturma/silme/foto.
- Misafir mesajları ve Ses Ver! moderasyonu.
- Kategori sıralama/taşıma, `store_products.sort_order` yönetimi.

## Tamamlanma ölçütü
Yönetici Claude'a "Latte'yi Görükle'de pasife al" veya "Tüm tatlılara %8 zam yap" dediğinde:
önizleme tablosu gelir → onaylayınca uygulanır → audit'te görünür → "geri al" ile eski haline döner;
hiçbir satır silinmez; flag kapalıyken endpoint yoktur; testler (yeni olanlar) yeşildir.

## Uygulama notları (2026-12-06)
- Aşama 0 bulguları: testler `qr_menu_test` (pgsql, ayrı DB) kullanır ve `tests/TestCase.php` canlı DB'de çalışmayı reddeder; ancak
  canlıda config önbelleği varsa test için `APP_CONFIG_CACHE/APP_ROUTES_CACHE` boş bir yola yönlendirilmelidir. Menü cache'li DEĞİL
  (`MenuService`/`MenuController`'da Cache yok) → temizlenecek anahtar yok. Global `products.is_active` menüde filtrelenmiyor →
  araçlar ona dokunmaz. Kampanya galerisi (`MenuService`) pivot `is_active`'ini filtrelemiyor (pasif ürün kampanya sekmesinde görünebilir).
  Cache sürücüsü: `database` (kalıcı). Taban test durumu: 4 bilinen kırık (ProductCreateTest, PrivacyPageTest, GuestMessageTableLinkTest, MenuMemberPropsTest).
- Sapmalar (ilk sürüm): `bulk_adjust_price` için en az bir filtre (category_id/product_ids) zorunlu; `attach_if_missing` "all" ve `portion` ile
  kullanılamaz; `mode=set` için `portion` zorunlu; config'e `token_expires_days` ve `rate_limit_per_minute` eklendi; `McpForceJson`
  middleware'i eklendi (auth hatası redirect yerine 401 JSON).

## Güncelleme: OAuth (2026-12-06)
Karar (kullanıcı): ERP'deki MCP gibi çalışsın; MCP istemcisi bağlanır, tarayıcıda siteye yönlendirilir, yönetici panel
e-posta/şifresiyle girer ve bağlantıyı onaylar. claude.ai ve mobil connector da bu yolla çalışır. Yukarıdaki "Bearer-header
sınırlaması" ve "Faz 2: Passport" notları BU güncellemeyle aşılmıştır.
- **Paket:** `laravel/passport` v13 (Laravel 12 / PHP 8.2-8.3 uyumlu). Migration'lar yayınlandı (`oauth_*` tabloları), ÇALIŞTIRILMADI;
  `passport:keys` çalıştırılmadı (kullanıcı adımı).
- **Akış:** `Mcp::oauthRoutes('oauth')` (well-known metadata + `POST /oauth/register` dinamik istemci kaydı) + Passport'un `/oauth/authorize`
  ve `/oauth/token` rotaları. Girişsiz kullanıcı `login` adlı rotaya (`/mcp/login`, yalnızca bayrak açıkken) düşer, o da Filament girişine
  (`/admin/login`) yönlendirir; Passport istenen adresi `redirect()->guest()` ile oturuma yazdığı için Filament girişten sonra
  (`redirect()->intended`) OAuth yetkilendirme adresine döner. Onay ekranı: `resources/views/mcp/authorize.blade.php` (Türkçe, Onayla/Reddet).
- **Flag:** `Passport::ignoreRoutes()` `AppServiceProvider::register()`'da çağrılır (Passport kendi rotalarını kaydetmez);
  `/oauth/*`, well-known, `login` ve MCP rotalarının hepsi `routes/ai.php` içinde `MCP_ADMIN_ENABLED` arkasındadır. Bayrak kapalıyken yeni rota yoktur (testle doğrulandı).
- **Guard:** `config/auth.php`'ye `api` (driver `passport`) eklendi; `web` değişmedi. Passport'un `HasApiTokens`'ı Sanctum'unkiyle
  çakıştığı için `User` Sanctum trait'inde kaldı; Passport guard'ı yalnızca `withAccessToken()` çağırır, ikisi birlikte çalışır (testle doğrulandı).
- **Sanctum KORUNDU** (Claude Code gibi header gönderen istemciler için yedek, `mcp:token`). Rota: `auth:sanctum,api` (Sanctum önce; Passport guard'ı tanımadığı bearer'da Authorization başlığını boşaltır).
- **Yetki:** `EnsureMcpAdmin`: gerçek token şart (OAuth: scope `mcp:use`; Sanctum: ability `mcp:admin`; oturum/transient token geçmez) + kullanıcı panel
  kullanıcısı (`User::canAccessPanel`) + `MCP_ADMIN_EMAILS` DOLUYSA o liste. Liste BOŞSA tüm panel kullanıcıları izinli (artık zorunlu değil).
  Onay ekranı uç noktalarında (`EnsureMcpPanelUser`) izinsiz kullanıcı 403 alır.
- **Riskler:** (1) `passport:keys` çalıştırılmadan bayrak açılırsa token'sız/Sanctum-dışı isteklerde `api` guard anahtar yokluğundan 500 verir. (2) Dinamik kayıt herkese açık (MCP standardı); yalnızca giriş + onay sonrası token çıkar, ama `oauth_clients` tablosu şişebilir.
  (3) `mcp.redirect_domains` varsayılanı `*`; sıkılaştırmak için `config/mcp.php` yayınlanıp claude.ai alan adlarıyla sınırlanabilir. (4) Gerçek tarayıcı akışı canlıda denenmedi (bayrak kapalı).
