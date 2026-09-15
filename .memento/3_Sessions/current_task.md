# Current Task

## Şu An / Now
2026-09-15 (akşam) oturumu: **analitik sertleştirme** — `docs/PLAN-analytics-hardening.md`
Phase 1–4 kodlandı, test edildi ve commitlendi (`a07b57b`..`5c1b8b2`).
Canlıda `config:cache` yenilendi (yeni `config/analytics.php` yüklenmeden
`/tracking/hit` 18:29–18:41 arası 500 verdi; düzeltildi, doğrulandı).
Yedekler: `storage/backups/qr_menu_db_full_20260915_182821.dump` (+ analytics-only
dump, uploads tar, worktree patch).

**Deploy adımları — durum (2026-09-15 gece, kullanıcı elle uyguladı, Claude doğruladı):**
1. ✅ `migrate --force` çalıştı → `2026_09_15_180000_add_analytics_indexes` [16] Ran
2. ✅ `optimize` çalıştı → `bootstrap/cache/config.php` ve `routes-v7.php` tazelendi (18:59)
3. ❌→**kalıcı iptal**: kullanıcı `www-data` crontab'ına `schedule:run` satırını
   eklemekten **vazgeçti** ("cronu çalıştırmadım çünkü ondan vazgeçtim"). Bir daha
   önerilmeyecek — bilinçli karar, blocker değil.
4. ⬜ `/admin/analytics` sayfasının gözle doğrulanması hâlâ açık (login gerektiği
   için Claude yapamıyor); kullanıcı kendi kontrol edebilir.
   ~~İlk prune~~ → **iptal**: kullanıcı prune yerine tam sıfırlama tercih etti
   (aşağıdaki insights planı §8).

**`docs/PLAN-analytics-insights.md`** — plan yazıldı, commitlendi (`e698cdc`), ve
**2026-09-15 gece §10'daki tüm 5 karar cevaplandı** (plan dosyasına işlendi):
1. Müzik etkisi sütunu → iptal
2. Davranış sayfası → ayrı sayfa
3. Ürün detay süresi → 600 sn'de kırpılıyor
4. Sıfırlama → tam sıfırlama (TRUNCATE CASCADE, guest_messages+song_requests korunur)
5. Floyd Google review URL → **atlandı**. CID'den türetilen writereview linki
   denendi, canlıya yazıldı, kullanıcı test etti çalışmadı, geri alındı (null).
   `g.page/r/.../review` linki yalnızca Google Business Profile'a (işletme sahibi
   hesabı) giren biri için Maps'te "Yorum iste" özelliğinden üretilebiliyor, Floyd'da
   böyle bir erişim yok. Floyd review hunisinde şimdilik yer almıyor,
   `stores.id=2.google_review_url = null`. İleride erişim olursa eklenebilir.

**Bu oturumda eklenen yeni kapsam (commit #5'e dahil edildi):**
- Telegram bildirimlerine masa bilgisi: `guest_messages.table_id` (yeni FK,
  `tracking_visit_id`→`Visit.table_id` üzerinden dolduruluyor), `GuestMessage::table()`
  ilişkisi, ortak helper ile "🪑 Masa 7" / bilinmiyorsa "🪑 Masa: Bilinmiyor" satırı
  hem `ProcessGuestMessage::plainText()` hem `SongRequest::telegramText()`'te.
  `song_requests`'e ikinci kolon yazılmıyor, ilişki üzerinden okunuyor.
- `TableOccupancyTable` adı **`TableQrActivityTable` olarak düzeltildi**: gerçek
  fiziksel doluluk ölçülemiyor (QR okutmayan görünmez), yalnızca QR tarama
  sıklığı/tahmini devir hızı — panelde "doluluk" değil bu çekinceyle sunulacak.

**§7'deki 3 şüphe doğrulandı (2026-09-15 gece):**
1. Kampanya çift sayım → bug yok, gerçek davranış (kampanya varsayılan sekme).
2. `activeSubCategory` id çözümü → **gerçek bug bulundu**: "En Çok Satanlar"
   sözde kategorisinde `sub.id` sayısal değil (`MenuService.php:144`), heartbeat
   422 ile sessizce reddediliyor, o bölümde geçirilen süre hiç kaydedilmiyor.
   Fix commit #1'e eklendi: o bölümde heartbeat kategori id'si göndermeyi atla.
3. Heartbeat arka plan → sorun yok, `pagehide` beacon zaten planın bilinen eksiği.

**Commit #1 tamamlandı** (`54300bb`, canlıya henüz migrate edilmedi):
`interactions.meta` migration, `config/analytics.php` yeni tipler+whitelist,
`TrackingController@hit` model/id nullable + meta whitelist, `useTracking.js`
genel `trackEvent`, **En Çok Satanlar heartbeat bug'ı düzeltildi**
(`Index.jsx` artık yalnızca sayısal id gönderiyor). Testler yeşil (tek bilinen
kırık test `ProductCreateTest`, ilgisiz), `pint --dirty` temiz, `npm run build`
başarılı.

**Commit #2 tamamlandı** (`f73c7be`, canlıya deploy edilmedi):
`product_view` (600sn kırpma + pagehide/sendBeacon fallback), `filter`
(500ms debounce, heartbeat ile aynı doğrulanmış kategori id'si kullanılıyor —
§7 bug sınıfının tekrarı önlendi), `drawer_open` (source: button/review_popup),
`tab`. `npm run build` başarılı, backend testleri yeşil (tek bilinen kırık
test ilgisiz).

**Commit #3 tamamlandı** (`c814947`, canlıya deploy edilmedi):
`campaign_impression` (IntersectionObserver, oturum başına kampanya başına 1),
`CampaignFunnelTable` widget'ı (Analitik sayfasına eklendi: gösterim, tıklama,
CTR, Gösterim/Gün). Test eklendi, tüm testler yeşil (tek bilinen kırık test
ilgisiz), `pint --dirty` temiz, `npm run build` başarılı.

**Commit #4 tamamlandı** (`1bf36e3`, canlıya deploy edilmedi): Google review
hunisi kök neden fix'i — `handleGoogleRedirect` artık `handleDismiss()`
çağırmıyor, `google-clicked` backend'de `status='accepted'` sabitliyor,
`showed` başarılı olunca localStorage işareti hemen konuyor, 30 gün
sunucu tarafı tekilleştirme eklendi. 3 test eklendi, tümü yeşil.
**Not:** `GoogleReviewFunnel` widget'ının yeniden yazımı (kişi bazlı,
aralık+şube filtreli) burada değil, commit #7'de.

**Commit #5 tamamlandı** (`1ed50e8`, canlıya deploy edilmedi — migration dahil):
`guest_messages.visit_id`/`table_id`, Telegram'a masa bilgisi
(`GuestMessage::telegramTableLine()`), `visits.ended_at` her `hit`'te
güncelleniyor (60sn throttle, WHERE koşuluyla). 4 test eklendi, tümü yeşil.
**Bu oturumda bulunan yeni bug** (Eloquent gotcha): `GuestMessage`'da ilişki
`table()` değil `storeTable()` olmalı — taban Model sınıfının
`protected $table` (DB tablo adı) özelliğiyle çakışıyordu, sınıf içinden
`$this->table` ilişkiyi değil `"guest_messages"` string'ini döndürüyordu.
`Visit` modelinde de aynı isimde `table()` ilişkisi var (önceden mevcuttu,
bu oturumda dokunulmadı) — yalnızca DIŞARIDAN erişimde çalışıyor
(`$visit->table`), sınıf İÇİNDEN çağrılırsa aynı hataya düşer; ileride
`Visit` sınıfı içine kod eklenirse bu tuzağa dikkat.

**Commit #6 tamamlandı** (canlıya deploy edilmedi): yeni `BehaviorDashboard`
sayfası (/admin/behavior), `HasAnalyticsFilters` ortak trait, 7 yeni widget
(EntryCategoryTable, CategoryFlowTable, CategoryEngagementTable,
ProductDwellTable, SessionDepthStat, DietFilterStat, FoodDrinkByHourChart).
TopLikesTable/PollResultsWidget "(var)" reuse'u bilinçli atlandı (plana not
düşüldü). 8 test eklendi, tümü yeşil.

**Bu oturumda bulunan 4 yeni bug** (test yazarken yakalandı, hepsi düzeltildi):
1. PHP trait çakışması (`HasFiltersForm`+`HasAnalyticsFilters` aynı metod) →
   `insteadof` ile çözüldü.
2. Geçersiz `heroicon-m-leaf` ikon adı.
3. **Filament gotcha:** `Model::query()->fromSub(...)` kullanan tablo
   widget'larında, dıştaki subquery alias'ı model'in gerçek tablo adıyla
   (`categories`/`products`) aynı olmazsa Filament'in eklediği örtük
   `ORDER BY "tablo"."id"` tie-break'i SQL hatası veriyor. İleride benzer
   `fromSub` widget'ı yazılırsa bu tuzağa dikkat.
4. **Postgres gotcha:** `percentile_cont(...) WITHIN GROUP (...) OVER ()`
   desteklenmiyor (ordered-set aggregate window function olarak kullanılamaz)
   → `crossJoinSub` ile eşdeğerine çevrildi.
5. **PHP gotcha (DietFilterStat):** `$a = $b = $c = collect()` dördüne de
   AYNI Collection nesnesini atıyor (referans ataması) — ayrı `collect()`
   çağrılarına bölündü.

**Sıradaki: commit #7** — `feat(analytics): yoğunluk, masa QR aktivitesi,
sadakat, mesaj widget'ları` (§2.1, §2.4, §2.5 — Analitik sayfasına;
`GoogleReviewFunnel` yeniden yazımı da burada).
İçerik: 5 alışkanlık başlığı (yoğunluk, keşif, tercih, kampanya/mesaj, sadakat),
`interactions.meta` json + yeni olaylar (product_view, filter, drawer_open, tab,
campaign_impression), Google review hunisi düzeltmesi, "Davranış" adlı ikinci panel
sayfası, en sonda tam sıfırlama (guest_messages ve song_requests korunur).

**Google review hunisi neden yanlış** (bu oturumda bulundu, henüz düzeltilmedi):
`GoogleReviewPopup.handleGoogleRedirect` önce `handleDismiss()` çağırıyor → Google'a
giden herkes `accepted` sonra `dismissed` oluyor (6 accepted vs 2 redirected-dismissed).
"Görüldü" işareti yalnızca Hayır/X'te yazıldığı için cevapsız kapatan aynı kişiye
tekrar gösteriliyor (988 kişi, 1.828 gösterim, 584 cevapsız `showed`).

Bilinen: `tests/Feature/ProductCreateTest` önceden de kırık (`data.category_id`
form hatası), bu oturumla ilgisiz.

---
Önceki oturum (2026-09-15 gündüz):
2026-09-15 oturumu: "Ses Verin" misafir mesajları üzerine **şarkı isteği
sistemi** kuruldu ve canlıda uçtan uca doğrulandı (commit `c8d4194`).
Akış: misafir mesajı → kuyruk job'ı → Gemini mesajın şarkı isteği olup
olmadığını belirler ve sanatçı/şarkı çıkarır → mağazanın kendi Spotify
hesabında aranır → Telegram grubuna butonlu bildirim → butona basınca o
mağazanın Spotify çalma sırasına eklenir. Görükle'de gerçek istek iki kez
sıraya eklenerek doğrulandı; Floyd'da tespit + buton akışı çalıştı,
"Yok say" ile kapatıldı.

Aynı oturumda ayrıca:
- Misafir bildirimleri **WhatsApp bot'undan Telegram'a taşındı** (commit
  `f6bd757`); `whatsapp-bot.service` durduruldu ve açılıştan kaldırıldı.
- Bekleyen **StoreTables** (masa/QR yazdırma) çalışması commitlendi
  (`0c0b8bb`).
- **Performans:** site yavaşlamıştı; `artisan optimize` cache'leri
  oluşturuldu, WA bot + Chrome (~950 MB) kapatıldı, `now-playing`
  polling'i `TrackVisitor`'dan çıkarıldı. Yük 8.1 → 1.6, menü sayfası
  5.2 sn → 0.8 sn, `now-playing` 1.3 sn → 0.12 sn.
- Git remote URL'i `bderq/menu` → `Bderq/menu` olarak düzeltildi.

Oturumun sonunda "Ses Verin" bozuldu diye bildirildi; iki ayrı sorun
çıktı ve ikisi de düzeltildi: (1) `route:cache` yüzünden rate limiter
tanımları devre dışı kalmış ve form 500 veriyordu — tanımlar
`AppServiceProvider`'a taşındı (`b5c6a29`); (2) limit IP bazlı olduğu
için dükkân wifisindeki herkes tek kotayı paylaşıyordu — çerez bazlına
çevrildi, IP tavanı eklendi (`5dd605e`). `storage/backups/` de
`.gitignore`'a alındı (`d9e621a`).

## Sırada / Next
- **Yeni chat:** önce hardening deploy adımları 1–4 (kullanıcı komutları çalıştırır
  veya izin verir), sonra `PLAN-analytics-insights.md` §10 kararları alınır, §7
  şüpheleri doğrulanır, ardından §9 commit sırası (1→8) uygulanır, en son §8 sıfırlama.
- Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir, birleştirme
  mantığı gözden geçirilebilir (insights planı kapsamı dışında, ayrı karar).
- **Floyd'da gerçek sıraya ekleme testi** yapılmadı: Floyd'un Spotify'ında
  aktif cihaz çalarken menüden bir şarkı isteği gönderilip butona
  basılmalı. (Görükle'de doğrulandı, Floyd'da değil.)
- **Adminlere yönerge**: Telegram grubundaki diğer adminler için tek
  sayfalık kullanım açıklaması hazırlanması konuşuldu, henüz yazılmadı.
- **Repo dışı kurulum**: `/etc/systemd/system/qr-menu-queue.service` ve
  `qr-menu-telegram.service` ile `.env`'deki `GEMINI_*` / `TELEGRAM_*`
  değerleri git'te değil. Sunucu yeniden kurulursa elle oluşturulmalı.
- Önceki oturumdan devreden sorular hâlâ açık: business_logic.md'deki
  (1) analytics için "iş günü" sınırı, (2) aynı üründe çakışan kampanya
  kuralı; ayrıca `CampaignType::COLLECTIVE`'in README'de eksik olması.
- `prompt_patterns.md`'deki "birden fazla kez düzeltilen konular" bölümü
  hâlâ boş.

## Açık Sorular / Blockers
- ~~Insights planı §10 kararları~~ → çözüldü, hepsi cevaplandı (2026-09-15 gece).
- **§7'deki 3 şüphe** henüz doğrulanmadı — kodlamaya başlamadan önce kontrol edilmeli.
- ~~Deploy izni~~ → çözüldü: kullanıcı migrate+optimize'ı elle çalıştırdı, cron'dan
  kalıcı olarak vazgeçti (2026-09-15 gece).
- **Telegram grubundan şarkı isteği alınsın mı?** Kullanıcı gruba "massive
  attack çal" yazdı ve bir şey olmadı; sistem grup mesajlarını okumuyor
  (tasarım gereği, istekler yalnızca menüden gelir). Gruptan da istek
  kabul edilsin mi, karara bağlanmadı.
- **Sunucuda 8 adet eski Claude oturumu** ~1.5 GB RAM tutuyor, swap 1.2 GB.
  Kullanıcı bunları kapatmayı şimdilik istemedi; yoğun saatte yavaşlık
  tekrarlarsa ilk buraya bakılmalı.
- Devreden: iş günü sınırı, kampanya çakışma kuralı, `COLLECTIVE` tipi.
