# Current Task

## Şu An / Now

**`docs/PLAN-analytics-insights.md`** uygulanıyor, §9 commit sırasına göre.
Tüm §10 kararları ve §7 şüpheleri bu oturumda netleşti/doğrulandı
(`decisions.md`'de detaylı). **Commit #1-6 tamamlandı, commitlendi ve
canlıda çalışıyor** — bu projede ayrı bir deploy adımı yok, `/var/www/qr-menu`
doğrudan serve ediliyor, her commit anında canlıya çıkıyor (yalnızca DB
migration'ları ayrı manuel adım).

- **Commit #1** (`54300bb`): `interactions.meta`, genel `trackEvent`,
  "En Çok Satanlar" heartbeat bug fix'i (§7'de bulundu).
- **Commit #2** (`f73c7be`): `product_view`, `filter`, `drawer_open`, `tab`
  olayları.
- **Commit #3** (`c814947`): `campaign_impression` + `CampaignFunnelTable`.
- **Commit #4** (`1bf36e3`): Google review hunisi kök neden fix'i (§3) —
  `handleGoogleRedirect` artık `handleDismiss()` çağırmıyor, `google-clicked`
  backend'de `status='accepted'` sabitliyor, `showed` başarılı olunca
  localStorage hemen konuyor, 30 gün sunucu tarafı tekilleştirme.
- **Commit #5** (`1ed50e8`): `guest_messages.visit_id/table_id`, Telegram'a
  masa bilgisi, `visits.ended_at` throttle'lı güncelleme.
- **Commit #6**: `BehaviorDashboard` sayfası + 7 yeni widget (keşif/tercih).

Tüm migration'lar canlıda `Ran` durumda, `config:cache`+`optimize` tazelenmiş,
site ve "Ses Ver" formu kullanıcı tarafından test edilip **doğrulandı**.

## 🔴 Bu oturumda yaşanan kritik olay — ÇÖZÜLDÜ, ders çıkarılmalı
`decisions.md`'de tam detay var ("Incident" kaydı). Özet: Claude bir widget
bug'ını debug ederken `php artisan tinker`'ı `DB_DATABASE=qr_menu_test`
önekini unutarak çalıştırdı → komut production'a (`qr_menu_db`) gitti,
debug amaçlı bir `Store::create()` prod'a yazıldı, gerçek veri (görünüşe
göre bir noktada) kayboldu, site 404 verdi. Yedekten (`storage/backups/
qr_menu_db_full_20260915_182821.dump`, 18:28) kurtarıldı — ilk `pg_restore
--clean` denemesi yarım kaldı (FK bağımlılıkları yüzünden `visits` bozuk
kaldı), kullanıcı temiz `DROP DATABASE`+`CREATE`+`pg_restore` ile düzeltti.
Restore migration takip tablosunu da eskiye döndürdüğü için 3 migration
(biri kısmen fiziksel uygulanmış) yeniden senkronlandı. **Kullanıcı "Ses
Ver" formunu test etti, çalıştı — olay tamamen kapandı.**

**Kalıcı kural (tech_stack.md'ye de işlendi):** Bu sunucuda ayrı dev/prod
DB yok — `qr_menu_db` = production, `qr_menu_test` yalnızca `phpunit.xml`
override'ıyla devreye giriyor. Herhangi bir `tinker`/`psql`/migration
komutundan önce bağlı DB açıkça teyit edilecek
(`DB::connection()->getDatabaseName()` veya `DB_DATABASE=` öneki).

**Commit #7 tamamlandı** (canlıda, migration gerektirmedi — şema değişikliği
yok, sadece PHP): `HeatmapWeekHour`, `TableQrActivityTable` (eski
`TopTablesTable`'ın yerine geçti, silindi), `ReturnWithinDayStat`,
`SongRequestStat`, `ReturningVisitorStat`, `VisitorSourcesTable`'a "Yeni vs
Dönen" sütunu, `GuestMessagesByHourTable`, `GoogleReviewFunnel` (eski
`GoogleReviewStatsWidget`'ın yerine geçti, silindi — kişi bazlı, aralık+şube
filtreli, "cevapsız" ayrı, URL'siz mağazada "Pasif" uyarısı). 10 test
eklendi, hepsi ilk denemede geçti (önceki commit'lerin tuzaklarından ders
alındı). Canlıda `/admin/analytics` ve `/gorukle` 500 vermiyor doğrulandı.

**Commit #8 tamamlandı** (`bd1ebd9`, canlıda): `AdminPanelProvider`'daki
`->discoverWidgets()` (TÜM `app/Filament/Widgets` sınıflarını otomatik ana
panele de ekliyordu) açık `->widgets([AccountWidget, StatsOverview,
MediaHubStats, PollResultsWidget])` listesine çevrildi — `canView()` kısıtı
yerine (17+ dosyayı tek tek değiştirmek yerine) tek satırlık, daha az
hataya açık bir çözüm. Analitik/Davranış sayfalarının kendi `getWidgets()`
listeleri panel seviyesindeki bu ayardan etkilenmiyor. Test panel kaydını
doğrudan kontrol ediyor (`Filament::getPanel('admin')->getWidgets()`) —
widget'lar lazy-load olduğu için HTML metin kontrolü işe yaramıyordu.
Canlıda `/admin` ve `/gorukle` 500 vermiyor doğrulandı.

**🔴→✅ Bulunan ve düzeltilen ayrı bir olay (test sızıntısı, `81ba3a1`):**
Kullanıcının oturum boyunca birkaç kez gördüğü "Massive Attack çalar
mısınız? / Masa 7 / Spotify bağlı değil" Telegram mesajları prod bug'ı
değildi — `GuestMessageTableLinkTest`'in kendisiydi. `phpunit.xml`
testler için `QUEUE_CONNECTION=sync` ayarlıyor (job hemen çalışıyor) ama
`TELEGRAM_BOT_TOKEN`/`GEMINI_API_KEY`'i override etmiyor (yalnızca DB ve
queue). Test gerçek `/api/{slug}/message` endpoint'ine POST atıp
`ProcessGuestMessage`'ı dispatch edince gerçek Gemini + gerçek Telegram
bot'u çağrıldı, testin kendi Spotify'sız test mağazası yüzünden gerçek
gruba "Spotify bağlı değil" mesajı düştü — commit #6-8 sırasında test
paketini birkaç kez çalıştırdığım için tekrarlandı. Fix: testte
`Queue::fake()`, `TestCase::setUp()`'a global `Http::preventStrayRequests()`
(TelegramService/SongRequestDetector/SpotifyService hepsi `Http` facade
kullanıyor — bundan sonra fake'lenmemiş hiçbir gerçek dış çağrı testlerde
sessizce geçmeyecek, hemen patlayacak). `jobs`/`failed_jobs` tabloları
0 satır — bekleyen başka sahte mesaj yok.

## Sırada / Next
1. **Commit #9** (§9, son adım) — Ops: 2-3 gün gözlem + §8 tam sıfırlama
   (TRUNCATE CASCADE, `guest_messages`+`song_requests` korunur). Bu proje
   ayrı deploy adımı olmadığından "deploy" kısmı zaten oldu (commit #1-8
   canlıda) — kalan tek şey **gerçek 2-3 günlük gözlem süresi** ve ardından
   kullanıcının açık onayıyla tam sıfırlama. **Bu adım otomatik/loop içinde
   çalıştırılmayacak** — üretim verisini kalıcı silen bir işlem, bugünkü
   DB olayından sonra ekstra temkinli olunmalı; kullanıcı gözlem süresi
   geçtikten sonra kendisi "sıfırla" demeli. Not: `interactions.visit_id`
   foreign key'i restore sırasında tam eklenemedi (bkz. decisions.md) —
   bu sıfırlamayı engellemez, TRUNCATE zaten hepsini temizleyecek.
2. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması
   (login gerektiği için Claude yapamıyor, kullanıcı kontrol etmeli).
3. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir — ayrı
   karar, insights planı kapsamı dışında.
4. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de
   doğrulandı).
5. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
6. Devreden eski sorular: iş günü sınırı, kampanya çakışma kuralı,
   `CampaignType::COLLECTIVE`'in README'de eksik olması,
   `prompt_patterns.md`'deki boş bölüm.

## Açık Sorular / Blockers
- **Telegram grubundan şarkı isteği alınsın mı?** Karara bağlanmadı (sistem
  şu an yalnızca menüden gelen istekleri okuyor, grup mesajlarını okumuyor).
- **Sunucuda eski Claude oturumları** RAM tutuyor — kullanıcı şimdilik
  kapatmak istemedi.
- Repo dışı kurulum (`qr-menu-queue.service`, `qr-menu-telegram.service`,
  `.env`'deki `GEMINI_*`/`TELEGRAM_*`) git'te değil, sunucu yeniden kurulursa
  elle oluşturulmalı.
