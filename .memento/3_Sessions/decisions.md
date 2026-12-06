# Decisions Log

<!-- Append-only. Never delete an entry — mark it SUPERSEDED instead so the
     "why" behind old choices stays visible. Newest at the bottom or top,
     pick one and stay consistent. -->

## Template

### [YYYY-MM-DD] Decision: <short title>
- **Chose:** <what was decided>
- **Why:** <the reasoning / constraint that drove it>
- **Affects:** <link to current_task.md section it changes, e.g. "Sırada → step X">
- **Supersedes:** <link to a prior entry, or "none">

<!-- Example entry:

### 2026-07-21 Decision: Use queue-based email sending instead of sync
- Chose: dispatch email jobs to a queue worker instead of sending inline
- Why: sync sending was blocking checkout requests under load
- Affects: current_task.md → Sırada: "wire up queue worker"
- Supersedes: none

-->

### 2026-07-26 Decision: Install Memento by direct file copy, not git submodule
- **Chose:** Copy `CLAUDE.md`, `.memento/`, and `.claude/skills/memento-*`
  directly into the qr-menu repo instead of adding Bderq/memento as a git
  submodule.
- **Why:** User explicitly chose this over submodule to avoid submodule
  workflow complexity; project had no existing `CLAUDE.md` or
  `.claude/skills/`, so there was no conflict risk either way.
- **Affects:** current_task.md → Şu An (Memento kurulumu)
- **Supersedes:** none

### 2026-07-26 Decision: Communication style — terse, confirm-before-acting
- **Chose:** Short responses, no trailing summaries; state the plan and
  wait for confirmation before non-trivial code edits (not just risky/
  irreversible ones).
- **Why:** User's explicit preference, captured via AskUserQuestion during
  memento-init population of `prompt_patterns.md`.
- **Affects:** `.memento/1_Rules/prompt_patterns.md` (source of truth for
  this rule); current_task.md going forward should reflect plan-first
  behavior.
- **Supersedes:** none

### 2026-07-26 Fix: business_logic.md had two factual errors, corrected after verification
- **Symptom:** Initial AUTO-DETECTED pass claimed 4 campaign types and
  cited wrong line numbers/scope for the duplicated percentage-discount
  formula.
- **Root cause:** `app/Enums/CampaignType.php` actually defines 5 cases
  (missing `COLLECTIVE`, which the README also omits); the discount
  formula is duplicated across 4 call sites (2 in `CampaignService.php`,
  2 in `MenuService.php`), not 2 as first assumed.
- **Affects:** `.memento/2_Knowledge/business_logic.md` (corrected in
  place with verified file:line references).
- **Supersedes:** none (same session, caught before user relied on it)

### 2026-09-15 Decision: Guest notifications moved from WhatsApp bot to Telegram
- **Chose:** `GuestMessageController` artık `WPBOT_WEBHOOK_URL`
  (localhost:3000'deki ayrı WhatsApp bot servisi) yerine Telegram Bot
  API'ye bildirim gönderiyor. `WPBOT_*` env değişkenleri kaldırıldı;
  `whatsapp-bot.service` durduruldu ve açılıştan çıkarıldı (silinmedi,
  `systemctl enable --now whatsapp-bot` ile geri gelir).
- **Why:** Kullanıcı talebi. Yan fayda: WA bot + puppeteer Chrome ~950 MB
  RAM tutuyordu, kapatılınca sunucu belirgin rahatladı.
- **Affects:** current_task.md → Şu An; `app/Http/Controllers/GuestMessageController.php`
- **Supersedes:** none

### 2026-09-15 Decision: Şarkı isteği Spotify çağrıları qr-menu içinde kalsın (spotify-agent'a gitmesin)
- **Chose:** Spotify arama + sıraya ekleme qr-menu'nün kendi
  `SpotifyService`'inde, mağaza başına `stores` tablosundaki kimlik
  bilgileriyle yapılır.
- **Why:** Aynı sunucuda `/var/www/spotify-agent` (music.crashtheroof.com)
  adlı ayrı bir Laravel uygulaması var; UI'dan OAuth akışı, yazma
  yetkili token'ları ve lokasyon-cihaz eşlemesi hazır. İki seçenek
  sunuldu (A: agent'a iç API ekleyip kapı olarak kullan, B: qr-menu
  doğrudan Spotify'a gitsin) ve **kullanıcı B'yi seçti** — tek projede
  kalmak istedi. Bedeli kabul edildi: her mağaza için ayrı Spotify
  uygulaması + elle token, aynı çalar üzerinde iki bağımsız kontrolcü.
- **Affects:** current_task.md → Şu An; `app/Services/SpotifyService.php`
- **Supersedes:** none

### 2026-09-15 Decision: Şarkı isteği tespiti Gemini ile; model `gemini-3.5-flash-lite`'a sabitlendi
- **Chose:** Google Gemini REST (`generateContent`, JSON şema çıktısı),
  model `.env`'den ayarlanabilir, varsayılan `gemini-3.5-flash-lite`.
  SDK eklenmedi.
- **Why:** Kullanıcı ücretsiz kotası yeterli olduğu için Gemini'yi seçti.
  Model seçimi deneyerek bulundu: `gemini-2.5-flash` yeni anahtarlara
  **404** veriyor ("no longer available to new users"), `gemini-3.6-flash`
  zaman zaman 15 sn'yi aşıp timeout'a düşüyordu; `3.5-flash-lite` ~0.8 sn
  ve test edilen 7/7 Türkçe mesajda doğru sonuç verdi (bozuk yazımlar
  dahil: "masive atack teardrop" → Massive Attack / Teardrop).
- **Affects:** `app/Services/SongRequestDetector.php`, `config/services.php`
- **Supersedes:** none

### 2026-09-15 Fix: Telegram webhook sunucuya ulaşamadı → long-polling'e geçildi
- **Symptom:** Butona basılınca hiçbir şey olmuyordu. `getWebhookInfo`
  sürekli `"Connection timed out"` döndürüyordu; tıklamalar ya hiç
  gelmiyor ya 30+ sn sonra geliyordu.
- **Root cause:** Kesin sebep bulunamadı — ufw'de blok yok, nginx'te
  `deny` yok, fail2ban/crowdsec kapalı, sunucu dışarıdan erişilebilir
  durumda; Telegram'ın (91.108.5.3) istekleri sonunda 204 ile
  ulaşıyordu ama güvenilmez gecikmeyle. Telegram→sunucu yönü güvenilmez
  kabul edildi.
- **Fix:** Webhook silindi; `php artisan telegram:poll` (long-polling,
  `getUpdates`) yazıldı ve `qr-menu-telegram.service` olarak systemd'ye
  alındı. Callback işleme mantığı controller'dan `TelegramCallbackHandler`
  servisine taşındı ki webhook ve polling aynı kodu kullansın —
  webhook controller'ı ve `telegram:set-webhook` komutu duruyor, ileride
  geri dönülebilir.
- **Affects:** current_task.md → Şu An; `app/Console/Commands/TelegramPoll.php`
- **Supersedes:** none

### 2026-09-15 Fix: qr-menu'nün hiç kuyruk worker'ı yokmuş
- **Symptom:** İlk şarkı isteği job'ı `jobs` tablosunda öylece bekledi,
  hiç işlenmedi.
- **Root cause:** Sunucuda çalışan 3 `queue:work` süreci ERP ve
  spotify-agent projelerine aitti; qr-menu için systemd unit'i hiç
  oluşturulmamıştı. Proje bugüne dek senkron çalıştığı için fark
  edilmemiş.
- **Fix:** `/etc/systemd/system/qr-menu-queue.service` (diğer projelerin
  unit'leriyle aynı kalıpta) oluşturuldu ve enable edildi.
- **Affects:** current_task.md → Sırada (repo dışı kurulum notu)
- **Supersedes:** none

### 2026-09-15 Decision: Net eşleşmede tek buton, belirsizde 3 aday
- **Chose:** LLM hem sanatçı hem şarkı adı çıkardıysa **ve** Spotify'ın
  ilk sonucu (normalize edilmiş metin karşılaştırmasıyla) ikisini de
  içeriyorsa Telegram'da tek "▶ Sıraya ekle" butonu gösterilir; aksi
  halde ilk 3 aday listelenir. Her iki durumda "✖ Yok say" bulunur.
- **Why:** İlk sürüm hep 3 aday gösteriyordu; kullanıcı "Tarkan Şımarık
  zaten belli, neden 3 seçenek?" diye sordu. Tek butona indirmek net
  isteklerde gürültüyü kaldırıyor, 3 aday ise şarkı adı yazılmamış
  ("şu duman şarkısını açın") veya cover/remix karışan durumlarda
  yanlış şarkıyı sıraya sokmayı önlüyor. Kullanıcı bu ara yolu seçti.
- **Affects:** `app/Models/SongRequest.php` (`isConfidentMatch()`)
- **Supersedes:** none

### 2026-09-15 Decision: Eşzamanlı buton basımına atomik kilit
- **Chose:** Butona basıldığında tek bir `UPDATE ... WHERE status =
  'pending'` ile istek `processing`'e çekilir; etkilenen satır 0 ise
  ikinci basan kişiye "zaten işleniyor/eklendi" uyarısı döner. İşlem
  sonunda `finally` bloğu `processing` kalmışsa `pending`'e geri alır.
- **Why:** Kullanıcı "iki kişi aynı anda basarsa ne olur?" diye sordu.
  Mevcut güvence yalnızca polling'in tek süreçli olmasından geliyordu —
  koddan gelen bir garanti değildi; webhook'a dönülürse (PHP-FPM
  paralel çalışır) veya ikinci bir poller açılırsa şarkı iki kez
  eklenebilirdi. Paralel iki süreçle test edildi: `claimed=1` / `claimed=0`.
- **Affects:** `app/Services/TelegramCallbackHandler.php`
- **Supersedes:** none

### 2026-09-15 Fix: Spotify yazma yetkisi her mağaza için yeniden izin gerektirdi
- **Symptom:** Sıraya ekleme denemesi Görükle'de `401 "Permissions
  missing"`; Floyd'un token'ı ise aynı gün `invalid_grant` ile tamamen
  geçersizleşti. Görükle'nin izin linki `redirect_uri: Not matching
  configuration` hatası verdi.
- **Root cause:** (1) Spotify token'ı izin anındaki scope'larla sınırlı;
  mevcut token'a sonradan `user-modify-playback-state` eklenemiyor,
  hesap sahibinin yeniden onayı şart. (2) Her mağazanın **ayrı Spotify
  uygulaması** olduğu için redirect URI'nin her uygulamanın Dashboard
  ayarlarına tek tek eklenmesi gerekiyor. (3) Refresh token'lar hesap
  tarafından iptal edilebiliyor.
- **Fix:** Floyd ve Görükle `user-read-currently-playing` +
  `user-read-playback-state` + `user-modify-playback-state` ile yeniden
  yetkilendirildi. Yeni mağaza bağlarken izin linkine yazma scope'u
  baştan konmalı, yoksa aynı iş iki kez yapılır.
- **Affects:** current_task.md → Sırada (Floyd testi); `stores` tablosu
- **Supersedes:** none

### 2026-09-15 Fix: `route:cache` rate limiter tanımlarını devre dışı bıraktı (kendi yol açtığımız regresyon)
- **Symptom:** "Ses Verin" formu bazı kullanıcılarda **500** vermeye
  başladı; log'da `Rate limiter [guest-message] is not defined`. Anket
  oylaması (`poll-vote`) da aynı durumdaydı.
- **Root cause:** Performans için `php artisan route:cache` çalıştırıldı.
  Route cache açıkken `routes/web.php` her istekte yüklenmez; limiter'lar
  o dosyanın tepesinde `RateLimiter::for(...)` ile tanımlı olduğu için
  hiç kaydedilmiyor, `throttle:guest-message` middleware'i de bulamıyor.
- **Fix:** Tanımlar `AppServiceProvider::boot()`'a taşındı. **Kural:**
  bu projede route cache kullanıldığı sürece `RateLimiter::for()`,
  `Route::bind()` gibi çağrılar route dosyasında durmamalı.
- **Affects:** `app/Providers/AppServiceProvider.php`, `routes/web.php`
- **Supersedes:** none

### 2026-09-15 Decision: Sesverin limiti IP yerine ziyaretçi çerezinde
- **Chose:** Günlük 2 mesaj hakkı `qr_menu_visitor_id` çerezi başına
  sayılır (çerez yoksa IP'ye düşer); ayrıca IP başına saatte 20 mesaj
  tavanı eklendi.
- **Why:** Kullanıcı PC'den hakkını doldurup telefondan denediğinde
  "hakkın bitti" aldı — dükkânın wifisindeki herkes tek public IP'den
  çıktığı için **tüm mekân** günde 2 mesajla sınırlıydı; akşam
  yoğunluğunda üçüncü müşteriden sonra kimse istek gönderemezdi.
  Mobil veride de CGNAT yüzünden benzer çakışma olabiliyor. Çerez
  silinerek aşılabilir ama kafe için kabul edilebilir; IP tavanı tek
  kişinin grubu boğmasını engelliyor. Günlük hak kullanıcı tercihiyle
  2'de bırakıldı.
- **Affects:** `.memento/2_Knowledge/business_logic.md` ("Ses Verin"
  bölümü); `app/Providers/AppServiceProvider.php`
- **Supersedes:** none

### 2026-09-15 Fix: now-playing polling'i her 10 sn'de ziyaretçi takibi tetikliyordu
- **Symptom:** Site gözle görülür yavaşladı (yük 8.1, menü sayfası 5.2 sn).
  Nginx log'unda son 200 isteğin 80'i `/api/{store}/now-playing`.
- **Root cause:** Polling isteği de `TrackVisitor` middleware'inden
  geçiyordu; her tık başına mağaza + ziyaretçi + ziyaret sorguları ve
  bir `last_seen_at` yazması üretiyordu. Açık her menü, hiçbir şey
  yapılmasa bile 10 sn'de bir 4-5 sorgu + 1 yazma demekti.
- **Fix:** Route'a `withoutMiddleware(TrackVisitor::class)` eklendi.
  DİKKAT: `TrackVisitor` hem route grubunda hem `bootstrap/app.php`'de
  tüm `web` grubuna ekli — gruptan çıkarmak yetmez, açıkça devre dışı
  bırakmak gerekir. Ziyaret süresi `started_at`'e göre ölçüldüğü için
  analitik bozulmadı; doğrulandı (polling'de `last_seen_at` sabit,
  sayfa isteğinde güncelleniyor).
- **Affects:** `routes/web.php`
- **Supersedes:** none


### 2026-09-15 Decision: Analitik sertleştirme — bot/bilinmeyen slug ziyaret açmaz, prune + indeks + filtreli panel
- **Context:** Analitik incelemesi: son 7 günde 6.113 ziyaretin yalnızca
  1.238'inde etkileşim vardı; 1.890 ziyaret şubesizdi; 94.894 ziyaretçinin
  75.981'i hiçbir ziyarete bağlı değildi. Kaynaklar: (1) `/{store_slug}`
  tek segmentli her yolu (`/.env`, `/phpinfo.php`) yakalayıp kayıt açıyordu,
  (2) `TrackVisitor` hem route grubunda hem `bootstrap/app.php` web grubunda
  ekliydi → `/` yönlendirmesi dahil her web isteği şubesiz kayıt üretiyordu,
  (3) bot listesinde curl/HealthCheck/python yoktu, (4) `analytics:prune`
  hiç zamanlanmamıştı ve `visitors` tablosunu temizlemiyordu, (5) `visits`
  tablosunda PK dışında indeks yoktu.
- **Chose:** Mağaza bulunamazsa hiç kayıt açılmaz; tracking çağrısı 30 dk
  penceresi dışındaysa yeni (şubesiz) ziyaret açmaz; tanınan çerezi ve şubesi
  olmayan tracking çağrısı ziyaretçi de açmaz. `TrackVisitor` yalnızca route
  grubunda (global web grubundan çıkarıldı). Bot listesi `config/analytics.php`.
  `hit` ucu doğrulanır (422). `analytics:prune` günlük 04:30, `--days=90`
  (interactions, visits), `--visitors-days=180` (yalnızca ziyareti/oyu/review
  kaydı olmayan ziyaretçiler), Google review etkileşimlerine dokunmaz.
  Panel: `AnalyticsDashboard` Filament `Dashboard` + `HasFiltersForm`
  (24s/7g/30g/özel + şube); `AnalyticsRange` + `AnalyticsService`; ort. süre
  yalnızca heartbeat'li oturumlara bölünür; trend grafiği.
- **Why:** Panel kartları 4–5 kat şişikti; gerçek müşteri davranışı bot
  gürültüsünde kayboluyordu. Şubesiz ziyaret üretimini kaynağında kesmek,
  raporlarda filtrelemekten daha güvenilir.
- **Affects:** `app/Http/Middleware/TrackVisitor.php`, `bootstrap/app.php`,
  `config/analytics.php`, `app/Console/Commands/PruneAnalytics.php`,
  `routes/console.php`, `app/Filament/Pages/AnalyticsDashboard.php`,
  `app/Filament/Widgets/*`, `app/Services/AnalyticsService.php`,
  `app/Support/AnalyticsRange.php`, `docs/PLAN-analytics-hardening.md`
- **Supersedes:** "2026-09-15 Fix: now-playing polling" kaydındaki
  "gruptan çıkarmak yetmez, global web grubunda da ekli" notu — artık
  yalnızca route grubunda; `withoutMiddleware` hâlâ çalışır ama global
  ekleme yok.

### 2026-09-15 Decision: Test paketi ayrı Postgres veritabanı kullanır (`qr_menu_test`)
- **Context:** `php artisan test` sunucuda **üretim** veritabanına bağlanıyordu:
  `bootstrap/cache/config.php` (config:cache) phpunit.xml'deki sqlite ayarını
  eziyor. `RefreshDatabase` → `migrate:fresh` yalnızca `APP_ENV=production`
  onay istediği için (non-interactive'de vazgeçti) veri silinmedi.
  Ayrıca `MenuController` Postgres'e özgü SQL (`INTERVAL '6 hours'`)
  kullandığı için sqlite'ta zaten çalışmıyor.
- **Chose:** phpunit.xml → `pgsql` + `qr_menu_test` (sahibi `qr_menu_user`,
  `sudo -u postgres createdb -O qr_menu_user qr_menu_test` ile oluşturuldu).
  `tests/TestCase::setUpTraits` yalnızca `:memory:` veya `*_test` adlı
  veritabanına izin verir, aksi halde `RuntimeException`.
  Sunucuda çalıştırma: `APP_CONFIG_CACHE=/nonexistent/c.php
  APP_ROUTES_CACHE=/nonexistent/r.php APP_EVENTS_CACHE=/nonexistent/e.php
  php artisan test` (cache'i devre dışı bırakır, config:clear gerekmez).
- **Why:** Config cache temizlenseydi ilk `php artisan test` üretim
  veritabanını sıfırlayacaktı.
- **Affects:** `phpunit.xml`, `tests/TestCase.php`
- **Supersedes:** none


### 2026-09-15 Decision: Analitik içgörü planı — birim "oturum/masa", prune yerine tam sıfırlama
- **Context:** Kullanıcı analitik sistemini "taş gibi" yapıp neyin ölçülebileceğine
  karar vermek, sonra ziyaretçileri sıfırlayıp temiz başlamak istedi. Google review
  hunisinin hatalı olduğunu bildirdi; kök neden bulundu (aşağıdaki Fix kaydı).
- **Chose:** `docs/PLAN-analytics-insights.md` yazıldı; 5 alışkanlık başlığının
  hepsi kapsamda. Analiz birimi **oturum ve masa**, kişi değil (çerez/parmak izi
  kusurlu). Yeni olaylar tek `interactions` tablosuna `meta` json ile; yeni tablo
  yok. İki panel sayfası: Analitik (günlük) + Davranış (derin). **Prune ile
  kademeli temizlik yerine**, kod deploy edilip 2–3 gün doğru veri aktıktan sonra
  ziyaretçiye bağlı tüm tablolar TRUNCATE CASCADE ile sıfırlanacak;
  `guest_messages` ve `song_requests` korunur. Uygulama, §10 kararları ve §7
  doğrulamaları bitmeden **başlamaz** (kullanıcı kuralı).
- **Why:** `visitors` silmek cascade ile visits/interactions/votes/poll_votes/
  google_review_interactions'ı da siler; review verisi zaten hatalı olduğu için
  korumaya değmez, temiz başlangıç daha dürüst. Prune günlük bakım olarak kalır.
- **Affects:** `docs/PLAN-analytics-insights.md`; ileride `interactions`,
  `guest_messages`, `visits.ended_at`, `GoogleReviewPopup.jsx`, panel sayfaları
- **Supersedes:** "2026-09-15 Decision: Analitik sertleştirme" kaydındaki
  "ilk temizlik `analytics:prune --visitors-days=30`" adımı → iptal, yerine tam sıfırlama.

### 2026-09-15 Fix (tespit, henüz uygulanmadı): Google review hunisi yanlış sayıyor
- **SUPERSEDED → aşağıdaki "2026-09-15 Fix (uygulandı): Google review hunisi düzeltildi" kaydı.**
- **Symptom:** Widget'ta 6 "Evet", 2 "Google'a yönlenme" ama yönlenenler
  `dismissed` durumunda; 1.828 gösterim ama 988 kişi; 584 cevapsız `showed`.
- **Root cause:** (1) `GoogleReviewPopup.handleGoogleRedirect` önce
  `handleDismiss()` çağırıyor, o da PATCH `status=dismissed` gönderiyor → Google'a
  giden herkes accepted→dismissed oluyor. (2) `localStorage` "görüldü" işareti
  yalnızca Hayır/X'te konuyor; cevapsız kapatan kişi ertesi gün yeniden görüyor,
  sunucu tarafında tekilleştirme yok. (3) Widget tüm zamanlara bakıyor, tarih/şube
  filtresi yok; yalnızca Görükle'de URL tanımlı.
- **Fix (planlandı, PLAN-analytics-insights §3):** Google tıklamasında dismissed
  gönderme; `showed` başarılı olunca işareti hemen koy + sunucuda 30 gün
  `visitor_id+store_id` tekilleştirme; "cevapsız" ayrı durum; widget aralık+şube.
- **Affects:** `resources/js/Components/GoogleReviewPopup.jsx`,
  `app/Http/Controllers/GoogleReviewInteractionController.php`,
  `app/Filament/Widgets/GoogleReviewStatsWidget.php`
- **Supersedes:** none

### 2026-09-15 gece Fix (uygulandı, commit `1bf36e3`): Google review hunisi düzeltildi
- **Symptom:** bkz. yukarıdaki "tespit" kaydı — Google'a giden herkes
  `dismissed` görünüyordu, cevapsız kapatan kişi tekrar tekrar görüyordu.
- **Root cause:** aynı, yukarıdaki kayıt.
- **Fix:** `GoogleReviewPopup.handleGoogleRedirect` artık `handleDismiss()`
  çağırmıyor (yalnızca UI'ı kapatıp `google-clicked` POST ediyor).
  `GoogleReviewInteractionController@googleClicked` artık `status='accepted'`
  sabitliyor (frontend'de tekrar aynı hata olsa bile ikinci emniyet katmanı).
  `showed` POST'u başarılı olur olmaz `localStorage` işareti hemen konuyor
  (cevap beklenmiyor). Sunucu tarafı 30 gün `visitor_id+store_id`
  tekilleştirmesi eklendi. 3 test eklendi (`GoogleReviewInteractionTest`).
- **Affects:** `resources/js/Components/GoogleReviewPopup.jsx`,
  `app/Http/Controllers/GoogleReviewInteractionController.php`.
  Widget'ın (`GoogleReviewFunnel`) kişi bazlı + aralık/şube filtreli yeniden
  yazımı henüz yapılmadı, commit #7'de planlı.
- **Supersedes:** "2026-09-15 Fix (tespit, henüz uygulanmadı)" kaydı.

### 2026-09-15 gece Decision: Telegram bildirimlerine masa bilgisi (commit `1ed50e8`)
- **Chose:** `guest_messages.visit_id`/`table_id` (yeni nullable FK'ler);
  `TrackVisitor` middleware'in zaten doldurduğu `tracking_visit_id`'den
  `GuestMessageController::store()` içinde çözülüyor. `GuestMessage::
  telegramTableLine()` ortak helper'ı hem düz mesajlarda hem şarkı
  isteklerinde "🪑 Masa 7" ya da masa yoksa "🪑 Masa: Bilinmiyor" satırını
  basıyor (ikinci bir kolon `song_requests`'e yazılmıyor, ilişki üzerinden
  okunuyor). Canlıda doğrulandı (2026-09-15 21:14 civarı gelen gerçek
  Telegram mesajlarında "Masa: Masa 7" doğru göründü).
- **Why:** garson/admin şu an hangi masadan geldiğini bilmeden hareket
  ediyordu; kullanıcı bu konuşma sırasında istedi (bkz. "masa bazlı QR nasıl
  kullanılır" sohbeti).
- **Bug (bu sırada bulundu, düzeltildi):** `GuestMessage`'da ilişki adı
  `table()` DEĞİL `storeTable()` olmalı — Eloquent'in taban `Model`
  sınıfındaki `protected $table` (DB tablo adı) özelliğiyle çakışıyor;
  sınıf İÇİNDEN `$this->table` çağrılırsa ilişkiyi değil `"guest_messages"`
  string'ini döndürüyor (sınıf DIŞINDAN çağrılırsa `__get()` magic method
  devreye girip doğru çalışıyor — bu yüzden fark edilmesi zor). `Visit`
  modelinde de aynı isimde önceden var olan bir `table()` ilişkisi var,
  bugüne dek yalnızca dışarıdan çağrıldığı için sorun çıkarmadı; `Visit`
  sınıfının içine kod eklenirse aynı tuzağa dikkat.
- **Affects:** `app/Models/GuestMessage.php`, `app/Http/Controllers/
  GuestMessageController.php`, `app/Jobs/ProcessGuestMessage.php`,
  `app/Models/SongRequest.php`.
- **Supersedes:** none

### 2026-09-15 gece Decision: "Davranış" sayfası eklendi, TopLikesTable/PollResultsWidget reuse'u atlandı (commit #6)
- **Chose:** Yeni `BehaviorDashboard` (/admin/behavior) + `HasAnalyticsFilters`
  ortak trait (AnalyticsDashboard'dan çıkarıldı). 7 yeni widget: EntryCategoryTable,
  CategoryFlowTable (plandaki "Sankey" adı yanıltıcıydı, gerçekte tablo — adı
  düzeltildi), CategoryEngagementTable, ProductDwellTable, SessionDepthStat,
  DietFilterStat, FoodDrinkByHourChart. Planın §2.3'ünde "(var)" diye reuse
  önerilen `TopLikesTable` Analitik sayfasında bırakıldı (taşınmadı — düşük
  değerli bir iş, §9 commit tablosunda ayrı bir kalem değildi).
  `PollResultsWidget` hiç eklenmedi.
- **Why:** `PollResultsWidget` bu sayfaların `HasFiltersForm`/`AnalyticsRange`
  filtre mimarisini kullanmıyor — kendi `pollId`/`storeId` `filterUpdated`
  listener desenine sahip, anket seçici ayrı bir UI gerektiriyor; entegrasyon
  ayrı bir iş.
- **Bugs bulundu (test yazarken, hepsi düzeltildi):**
  1. PHP trait çakışması: `HasFiltersForm` ve `HasAnalyticsFilters` aynı
     `filtersForm()` metodunu tanımlıyor — `insteadof` ile çözüldü.
  2. `heroicon-m-leaf` diye bir ikon yok.
  3. **Filament gotcha:** `Model::query()->fromSub(...)` kullanan tablo
     widget'larında Filament örtük olarak `ORDER BY "model_tablosu"."id"`
     tie-break ekliyor; dıştaki subquery alias'ı model'in gerçek tablo adıyla
     (`categories`/`products`) aynı olmazsa SQL hatası veriyor.
  4. **Postgres gotcha:** `percentile_cont(...) WITHIN GROUP (...) OVER ()`
     desteklenmiyor (ordered-set aggregate window function olamıyor) —
     `crossJoinSub` ile aynı sonuç kümesi üzerinde ayrı bir agregat sorgusuna
     çevrildi.
  5. **PHP gotcha (`DietFilterStat`):** `$vegan = $vegetarian = $glutenFree
     = $any = collect();` dördüne de AYNI Collection nesnesini atıyordu
     (PHP'de nesne ataması referansla olur) — biri push edince hepsinin
     `count()`'u aynı (yanlış) değeri gösteriyordu. Ayrı `collect()`
     çağrılarına bölündü.
- **Affects:** `app/Filament/Pages/BehaviorDashboard.php`,
  `app/Filament/Pages/AnalyticsDashboard.php`,
  `app/Filament/Concerns/HasAnalyticsFilters.php`,
  `app/Filament/Widgets/{EntryCategoryTable,CategoryFlowTable,
  CategoryEngagementTable,ProductDwellTable,SessionDepthStat,
  DietFilterStat,FoodDrinkByHourChart}.php`
- **Supersedes:** none

### 🔴 2026-09-15 gece sonu Incident (KRİTİK, ÇÖZÜLDÜ): Claude production veritabanını yanlışlıkla sildi
- **Symptom:** `php artisan tinker` ile bir widget bug'ı debug edilirken
  `DB_DATABASE=qr_menu_test` öneki unutuldu → komut varsayılan bağlantı
  üzerinden **production** DB'sine (`qr_menu_db`) gitti. Debug amaçlı
  `Store::create()` çağrısı prod'a yazıldı; sonraki `Store::all()` sorgusu
  prod'da yalnızca 1 satır (o debug kaydı) kaldığını ortaya çıkardı — gerçek
  veri (Görükle, Floyd, ürünler, kategoriler, guest_messages, song_requests)
  kayıptı. Site 404 vermeye başladı.
- **Root cause:** Tam olarak DB'nin nasıl 1 satıra düştüğü kesin tespit
  edilemedi (muhtemelen bir `migrate:fresh` ya da benzeri komutun da
  yanlışlıkla varsayılan/prod bağlantısına gitmiş olması) — kesin delil
  yeniden kurulamadı. Kesin olan: Claude, komutu çalıştırmadan önce hangi
  veritabanına bağlı olduğunu hiç doğrulamadı.
- **Kurtarma (bu oturum sonunda yarım kaldı, sonraki oturum devralacak):**
  1. Yedek bulundu: `storage/backups/qr_menu_db_full_20260915_182821.dump`
     (18:28, bu oturumun tüm commit'lerinden önce).
  2. Claude'un `DROP DATABASE`/`pg_restore --clean` komutları auto-mode
     tarafından "Cloud Storage Mass Delete" diye engellendi (isabetli) —
     kullanıcı kendi terminalinden çalıştırdı.
  3. İlk `pg_restore --clean --if-exists` denemesi **kısmen başarısız oldu**:
     bu oturumda eklenen `guest_messages.visit_id/table_id` FK'leri yedeğin
     DROP sırasını bozdu, `visits` tablosu eski debug kayıtlarıyla (`id=1`)
     çakışıp yarım COPY oldu. Sonuç: `stores/products/categories/
     guest_messages/song_requests/visitors/interactions/store_tables` doğru
     geri geldi ama `visits` bozuk kaldı (9 satır, olması gereken on binlerce
     yerine) — site hâlâ hatalı.
  4. Kullanıcı temiz kurtarma komut dizisini (DROP DATABASE + CREATE
     DATABASE + `pg_restore` --clean OLMADAN, boş DB'ye) çalıştırdı — site
     `HTTP 200`'e döndü, tüm gerçek veri geri geldi (`visits` hariç düşük
     kaldı ama kullanıcı zaten §8 tam sıfırlamasında oraya dokunacaktı,
     sorun etmedi).
  5. **İkinci dalga:** Restore `migrations` takip tablosunu da eskiye
     döndürdüğü için 3 migration "Pending" kaldı — biri (`2026_09_15_180000_
     add_analytics_indexes`) fiziksel olarak KISMEN uygulanmış haldeydi
     (yalnızca `visits` tablosunun 4 index'i vardı, diğer 5 eksikti —
     muhtemelen ilk yarım kalan `pg_restore --clean` denemesinden kalma).
     Kullanıcı "Ses Ver" formunu denedi, kod (`guest_messages.visit_id/
     table_id` yazan) zaten canlıydı ama kolonlar yoktu → "HATA OLUŞTU".
     Eksik 5 index `CREATE INDEX IF NOT EXISTS` ile eklendi, migration
     elle işaretlendi, kalan 2 migration normal `migrate --force` ile
     çalıştı, cache tazelendi. **Kullanıcı formu tekrar denedi, çalıştı.**
  6. Görükle'nin Spotify bağlantısı da ayrıca doğrulandı (`hasSpotify()=
     true`) — olay sırasında görülen "Spotify bağlı değil" uyarısı yalnızca
     restore ortasındaki geçici bozuk DB anının yansımasıymış.
- **Alınan ders / kural (kalıcı, `tech_stack.md`'ye de işlendi):**
  1. Bu sunucuda ayrı dev/staging yok — tek `qr_menu_db` production var,
     `qr_menu_test` yalnızca `phpunit.xml`'in `DB_DATABASE` override'ıyla
     devreye giriyor. Herhangi bir `tinker`/`psql`/migration komutundan önce
     hangi DB'ye bağlı olunduğu **açıkça** teyit edilecek
     (`DB::connection()->getDatabaseName()` veya `DB_DATABASE=` öneki).
  2. Bu projede **ayrı bir deploy adımı yok** — `/var/www/qr-menu` doğrudan
     canlıda serve ediliyor, her commit anında canlıya çıkıyor. Yalnızca DB
     migration'ları manuel kalıyor — kod+migration içeren bir commit'ten
     sonra migration'ı unutmadan hemen `migrate --force` çalıştırılmalı,
     aksi halde kod-şema senkronsuzluğu canlıda anında hataya yol açar.
  3. Bir restore sonrası yalnızca veri değil, `migrations` takip tablosu da
     eski hale döner — restore sonrası **mutlaka** `migrate:status` kontrol
     edilmeli, kısmen uygulanmış migration'lara (fiziksel obje var ama
     tabloda "Pending") dikkat edilmeli.
- **Affects:** production `qr_menu_db` (veri + şema), commit #7 ve sonrası
  artık serbest.
- **Supersedes:** none

### 2026-09-15 gece sonu Fix (uygulandı, commit `81ba3a1`): Test paketi gerçek Telegram grubuna sahte mesaj gönderiyormuş
- **Symptom:** Kullanıcı oturum boyunca birkaç farklı saatte (20:57, 21:14,
  22:04) gerçek Telegram grubunda "Massive Attack çalar mısınız? / Masa 7 /
  bu mağazada Spotify bağlı değil" mesajları gördü, prod DB olayının bir
  parçası sanıp sordu.
- **Root cause:** `tests/Feature/GuestMessageTableLinkTest.php` tam olarak
  bu içerikle gerçek `/api/{slug}/message` endpoint'ine POST atıyor.
  `phpunit.xml` `QUEUE_CONNECTION=sync` ayarlıyor (job kuyruğa girmeden
  anında çalışıyor) ama `TELEGRAM_BOT_TOKEN`/`GEMINI_API_KEY`'i override
  etmiyor — yalnızca `DB_DATABASE` ve `QUEUE_CONNECTION`. Test kendi izole
  (Spotify'sız) "Görükle" mağazasını oluşturuyor; `ProcessGuestMessage` job'ı
  gerçek Gemini API ile şarkı isteği olarak algılayıp gerçek
  `TelegramService::sendMessage()` çağırıyor → gerçek gruba "Spotify bağlı
  değil" düşüyor. Test paketi bu oturumda commit #6, #7, #8 sırasında
  birkaç kez çalıştırıldığı için tekrarlandı.
- **Fix:** `GuestMessageTableLinkTest`'e `Queue::fake()` eklendi (job
  dispatch edildiği doğrulanıyor ama çalışmıyor). `TestCase::setUp()`'a
  global `Http::preventStrayRequests()` eklendi — `TelegramService`,
  `SongRequestDetector`, `SpotifyService` hepsi Laravel'in `Http` facade'ını
  kullanıyor; bundan sonra `Http::fake()` edilmemiş hiçbir gerçek dış
  çağrı testlerde sessizce geçmeyecek, anında exception fırlatacak.
- **Neden şimdiye kadar fark edilmedi:** `TestCase`'de zaten DB için benzer
  bir koruma vardı (`setUpTraits()` — yalnızca `:memory:` veya `*_test`
  DB'sine izin veriyor) ama dış HTTP çağrıları için eşdeğeri yoktu.
- **Affects:** `tests/TestCase.php` (global koruma, tüm gelecek testleri
  kapsar), `tests/Feature/GuestMessageTableLinkTest.php`
- **Supersedes:** none

### 2026-09-15 gece sonu Fix (uygulandı, commit `e68f4f8`): Masa re-scan oturumu güncellemiyordu
- **Symptom:** Kullanıcı sordu: "A3'ü okutup Ses Ver'e yazsam, sonra A8'i
  okutup tekrar yazsam sistem nasıl davranır?" Kod izlendi: ikinci mesaj da
  A3 olarak işaretlenirdi.
- **Root cause:** `TrackVisitor.php` yalnızca `! $visit->table_id` (oturumun
  masası hâlâ boşsa) güncelliyordu — aynı 30 dk'lık oturum penceresinde
  farklı bir masa okutulursa görmezden geliniyordu.
- **Fix:** Koşul `$visit->table_id !== $tableId`'ye çevrildi — her gerçek
  `?masa=` taşıyan sayfa yüklemesi (yalnızca menü sayfası bunu taşır, SPA'nın
  kendi XHR'ları taşımaz) oturumun masasını günceller. Test eklendi
  (A3→A8 re-scan, aynı visit güncelleniyor, yeni visit açılmıyor).
- **Affects:** `app/Http/Middleware/TrackVisitor.php`
- **Supersedes:** none

### 2026-09-19 Decision: Poster = slayt seti; 4 gösterim tipi (`welcome|story|snapshot|photo`)
- **Chose:** `posters` artık bir "set"; içerik yeni `poster_slides` tablosunda
  (`title, badge_text, body, caption, image_path, cta_*`, `sort`). `posters.type`
  gösterim tipini belirler: `welcome` (mevcut popup, tam 1 slayt), `story` (tam
  ekran, 3.4 sn otomatik, sağ/sol dokunuş), `snapshot` (bantlı şipşak fotoğraf
  yığını, üstte nokta göstergesi), `photo` (yalnızca fotoğraf). Story/snapshot/
  photo için 1–6 slayt. `Poster::getActive()` tek set döner; slaytsız set aktif
  sayılmaz. Frontend: `Components/Posters/` (`PosterHost`, `WelcomePopup`,
  `StoryPoster`, `SnapshotStack`, `PhotoPoster`). Vurgu rengi `store.theme_color`
  (`--store` CSS değişkeni), **sabit lacivert/mavi kullanılmaz**.
- **Why:** Kullanıcı tek tip popup yerine birden fazla gösterim tipi istedi.
  Tasarım, önce artifact'larda ("Poster Laboratuvarı") 6 taslakla denenip
  kullanıcı onayıyla seçildi: Story (B) ve Şipşak Yığın (F) beğenildi; dergi
  sayfası ve kart yığını **beğenilmedi**. "Sticker Banner", Ticker, Flyer Duvarı,
  VHS Glitch taslak olarak kaldı, uygulanmadı. Kullanıcı ayrıca: ✕ foto çerçevesinin
  siyah karesinin sağ üstüne gömülü olsun, kalan kart sayısı **yazı olarak
  gösterilmesin** (yalnızca nokta), şipşak arka planı siyah yerine loş menü olsun,
  **fotoğraf story/şipşak/karşılamada zorunlu olmasın** (yalnızca `photo` tipinde
  zorunlu — bu tip yalnızca görsel).
- **Migration/yedek:** eski `posters.{subtitle,body,image_path,badge_text,cta_text,cta_url}`
  önce slayta idempotent kopyalandı (`subtitle` `body`'nin ilk satırı oldu), bir
  sürüm sonra düşürüldü (`20c5d7d`). Her canlı migration öncesi
  `storage/backups/qr_menu_db_pre_*.dump` alındı.
- **Affects:** `app/Models/Poster*.php`, `PosterResource`, `resources/js/Components/Posters/`,
  `docs/PLAN-poster-types.md`, business_logic.md → "Poster sistemi"
- **Supersedes:** none

### 2026-09-19 Decision: Poster gösterim sıklığı — varsayılan her girişte, poster başına seçilebilir
- **Chose:** `posters.frequency`: `always` (varsayılan) | `hourly` | `daily` |
  `weekly` | `monthly`. Süre, posterin o cihazda **en son gösterilmesinden itibaren
  kayan pencere** (1 sa / 24 sa / 7 gün / 30 gün); `localStorage` anahtarı
  `poster_shown:{id}` = `{t, v: updated_at}`. Poster (veya bir slaytı) düzenlenirse
  pencere beklenmeden yeniden gösterilir. Sayfa yüklemesi başına en fazla bir kez açılır.
- **Why:** İlk uygulama (commit #3) "cihaz başına bir kere" (`poster_seen:{id}:{updated_at}`)
  idi; kullanıcı "her kullanıcı günde 1 kere mi görüyor" diye sorunca gerçek
  davranış açıklandı ve **varsayılanın her girişte** olmasını, gerekirse
  günde/haftada/saatte/ayda 1 seçilebilmesini istedi. Kayan pencere seçildi (06:00
  iş günü sınırı değil) çünkü öngörülebilir ve istemcide basit.
- **Bilinen sınır:** süre tarayıcıda tutulur — gizli sekme/başka cihaz/temizlenen
  site verisi her seçenekte yeniden gösterir.
- **Affects:** `PosterHost.jsx`, `PosterResource` (sıklık seçimi)
- **Supersedes:** "cihaz başına bir kere" gösterim kuralı (commit `f2ada19`,
  plan §5 varsayılanı) → SUPERSEDED, `34d699b`

### 2026-09-19 Decision: Poster haftalık takvimi — gün(ler) + tek saat aralığı, gece yarısı başladığı güne ait
- **Chose:** `posters.schedule_days` (json, ISO 1=Pzt..7=Paz; boş = her gün),
  `schedule_from`/`schedule_to` (time). Europe/Istanbul; başlangıç dahil, bitiş
  hariç. Bitiş < başlangıç = gece yarısını geçen aralık ve **başladığı güne
  aittir** (Cuma 22:00–02:00, cumartesi 02:00'ye kadar sürer; cumartesi 23:00'te
  çıkmaz). Tek saat girilmişse/ikisi eşitse saat penceresi yok sayılır (admin ikisini
  zorunlu tutar, eşitliği reddeder). `getActive()` önceliğe göre adayları alıp
  takvimi şu an uygun olan **ilkini** döner; `starts_at/ends_at` ile birlikte çalışır.
- **Why:** Kullanıcı ajanda gibi "haftanın hangi gün(ler)i, saat kaçla kaç arası"
  istedi. Pub gece etkinlikleri için gece yarısı geçen aralık şart; "başladığı
  güne ait" mantığı kullanıcının "Cuma gecesi" algısıyla örtüşüyor (kampanya
  planlamasındaki gece yarısı aralığı kuralıyla aynı ruh).
- **Sınırlar (bilerek):** günlere göre farklı saat yok — tek aralık (farklı saatler
  için ayrı poster); poster ekrandayken pencere bitince otomatik kapanmaz (yalnızca
  sayfa yüklenirken değerlendirilir). Admin listesinde "Takvim" özeti ve "Takvim dışı" durumu.
- **Affects:** `Poster::isScheduledAt()/scheduleSummary()`, `PosterResource`,
  `tests/Feature/PosterScheduleTest.php`
- **Supersedes:** none

### 2026-09-19 Fix: Slayt düzenlemesi posterin `updated_at`'ini güncellemiyordu
- **Symptom:** (Kullanıcı sorusundan öngörüldü, testle doğrulandı.) Yalnızca bir
  slaytın metni/fotoğrafı düzenlenince poster satırı değişmediği için `updated_at`
  değişmiyor; istemci "içerik değişti, yeniden göster" kararını `updated_at`'e
  bağladığından güncellenen poster daha önce görenlere gösterilmiyordu.
- **Root cause:** Eloquent yalnızca dirty attribute varsa `updated_at`'i günceller;
  Filament Repeater ilişkisi ebeveyni değiştirmeden slaytı kaydeder.
- **Fix:** `PosterSlide::$touches = ['poster']`.
- **Affects:** `app/Models/PosterSlide.php`
- **Supersedes:** none

### 2026-09-19 Fix: `validate()` yalnızca kuralı olan anahtarları döndürür — meta whitelist'i bozuldu (yakalandı, düzeltildi)
- **Symptom:** `TrackingController@hit`'e `meta.*` doğrulama kuralları eklenince
  mevcut `tab`/`filter` olaylarının meta'sı `null` kaydolmaya başladı (2 test kırıldı).
- **Root cause:** `$request->validate()` çıktısı yalnızca kural tanımlı anahtarları
  içerir; whitelist süzmesi `$data['meta']`'dan okuyordu.
- **Fix:** meta ham girdiden (`$request->input('meta')`) okunup tip başına
  whitelist'e göre süzülüyor; poster meta değerleri (`via`, `type`, `slides`,
  `index`, `at`) ayrıca **değer bazında** kısıtlı (serbest metin saklanmaz).
- **Affects:** `app/Http/Controllers/TrackingController.php`, `config/analytics.php`
- **Supersedes:** none

### 2026-09-19 Fix: Fotoğrafsız yer tutucu desen görünmüyordu (CSS katman sırası)
- **Symptom:** Fotoğrafsız slayt/şipşak karesi düz koyu çıkıyordu, `theme_color`
  çizgileri görünmüyordu (aynı hata artifact'ta da vardı).
- **Root cause:** CSS `background` listesinde **ilk katman en üsttedir**; opak
  `linear-gradient(#1c1c1c,#000)` ilk yazılınca şeffaf desenin üstünü kapatıyordu.
- **Fix:** desen ilk, opak gradient son (`Posters/shared.js` `placeholderBackground`).
- **Affects:** `resources/js/Components/Posters/shared.js`
- **Supersedes:** none

### 2026-09-19 Tooling notu: UI doğrulaması için izole önizleme + CDP (Chrome eklentisi bağlı değilken)
- **Chose:** Frontend değişikliklerini canlı DB'ye dokunmadan doğrulamak için proje
  kopyası (vendor symlink, `.env`'de `DB_DATABASE=qr_menu_test`, bootstrap/cache
  config yok) + `php -S` başka portta (8123 başka bir uygulamada!) + Node 22'nin
  yerleşik `WebSocket`'iyle Chromium CDP script'i (gerçek tıklama, ekran görüntüsü,
  istek gövdesi yakalama). Gerçek mobil UA gerekir (`HeadlessChrome` bot listesinde).
- **Neden not alındı:** (1) `--virtual-time-budget` framer-motion opacity animasyonunu
  0'da bırakıp yanıltıcı boş/yarı saydam ekran görüntüsü verir — CDP kullan.
  (2) `php artisan test` `qr_menu_test`'i sıfırlar; önizleme aynı DB'yi kullandığı
  için verisi silinir (yeniden tohumla, önizleme `cache:clear`'ı da temizle).
  (3) `pkill -f "php -S …"` kendi kabuğunu da öldürür — PID'i `/proc/*/cmdline` ile bul.
- **Affects:** yok (süreç bilgisi)
- **Supersedes:** none

### 2026-09-21 Decision: Çerez onayı — fonksiyonel ID ile analitik ayrıldı; onaysız = anonim günlük hash (15 gün)
- **Context:** Kullanıcı "cookie var, insanlara anlaşma imzalatmamız gerekiyor mu?" diye
  sordu. Kod incelendi: `qr_menu_visitor_id` çerezi + canvas parmak izi onaysız
  set ediliyor; parmak izi yalnızca **kimlik kurtarma** (çerez silinince eski
  visitor'a geri bağlama) için, asıl kimlik `TrackVisitor` middleware'indeki çerez
  UUID'si. Oy/anket/review/mesaj limiti aynı `visitors` satırına bağlı.
- **Chose:** Çerezin rolü ikiye bölündü. **Fonksiyonel ID** (çerez → `visitors`) her
  zaman set edilir, yalnızca oy/beğeni/anket/mesaj limiti içindir, onay istemez.
  **Analitik** yalnızca `qr_consent=1` varsa fonksiyonel visitor'a bağlanır (IP/UA,
  parmak izi, dönen ziyaretçi); yoksa ziyaret, günlük tuzlu hash'ten türeyen anonim
  `visitors` satırına (`is_anonymous`) bağlanır — IP/UA/parmak izi saklanmaz. Anonim
  satırlar **15 gün** sonra silinir (kullanıcı 90 önerisine "15 gün olsun" dedi;
  ziyaret/interaction kayıtları 90 günlük normal süreyle kalır — yorum A). Mevcut
  `visits`/`interactions` tabloları yeniden kullanıldı → dashboard'lar yeniden
  yazılmadı; yalnızca "dönen" mantığı anonimleri dışarıda tutar.
- **Kullanıcının yönlendirmeleri:** (1) "Hepsini zorunlu tutsam, Reddet olmasa?" →
  etiketle çözülmediği açıklandı (analitik/parmak izi zorunlu sayılmaz), kullanıcı
  hibrit yolu kabul etti. (2) Reddedenlerin verisini almaya devam etmek risk olarak
  anlatıldı, seçilmedi. (3) **"Reddet derse sayfa yenilenince yine soralım"** —
  "rızayı yıpratma" riski belirtildikten sonra kullanıcı bunu istedi; Reddet
  **kaydedilmiyor**, yalnızca Kabul kalıcı. (4) Banner metni kısaltıldı: "Menünün tüm
  özelliklerinden faydalanmak için çerezleri kabul edin. Detaylar" (uzun açıklama
  yalnızca `/gizlilik`'te). (5) Kabul'da sayfa yenilemesi sorulunca yenilemesiz seçenek
  önerildi, **cevaplanmadı** — mevcut hâl (yenileme) duruyor.
- **Bedeli (bilinçli kabul):** Google review popup'ı ve anket yalnızca onaylılara
  çıkar (geçmiş ziyaret koşulu); "Tekil Ziyaretçi" çok günlük aralıkta şişer.
- **Affects:** `TrackVisitor.php`, `TrackingController.php` (`fingerprint` 204),
  `bootstrap/app.php` (`encryptCookies(except: [qr_consent])`), `config/analytics.php`,
  `PruneAnalytics.php`, `ReturningVisitorStat.php`, `VisitorSourcesTable.php`,
  `ConsentBanner.jsx`, `useTracking.js`, `Menu/Index.jsx`, `privacy.blade.php`,
  migration `2026_09_21_100000_add_is_anonymous_to_visitors_table`, business_logic.md →
  "Ziyaretçi takibi ve çerez onayı"
- **Supersedes:** none (2026-09-15 "Sesverin limiti ziyaretçi çerezinde" hâlâ geçerli —
  o çerez artık "fonksiyonel ID"; çerezsiz düşüş yine IP'ye)

### 2026-09-21 Decision: /gizlilik sayfası sabit veri sorumlusu bilgileriyle
- **Chose:** Tek genel sayfa (`Route::view('/gizlilik','privacy')`, `TrackVisitor`
  dışında, `/{store_slug}` catch-all'ından önce). İki veri sorumlusu (Görükle → Crash
  Turizm…; Floyd → Kot Kafe…) ve e-posta sabit yazıldı (kullanıcı "bilgileri sabit yaz"
  dedi); saklama süreleri koddaki gerçek değerlerden (180/90/15 gün, 6 ay).
- **Why:** "Hiç eklemesem?" sorusuna: KVKK'da aydınlatma metninin yokluğu başlı başına
  ihlal (md. 18), "silmemi isteseydi silerdim" savunması geçmez; banner tek başına
  bilgilendirilmiş rıza sağlamaz.
- **Açık:** Metin bir avukat/KVKK danışmanına **okutulmadı**; süreler değişirse sayfa da
  güncellenmeli. Başka oturum sayfaya şarkı 👍/👎 oyunu ekledi (diskteki değişiklik).
- **Affects:** `resources/views/privacy.blade.php`, `routes/web.php`,
  `tests/Feature/PrivacyPageTest.php`
- **Supersedes:** none

### 2026-09-21 Fix: Canlı DB'de `visits.visitor_id` FK'sı yok → migration ilk denemede FAIL
- **Symptom:** `migrate --force` `constraint "visits_visitor_id_foreign" of relation
  "visits" does not exist` ile düştü. Bu sırada **kod canlıydı** (deploy adımı yok) ve
  `is_anonymous` kolonunu sorguluyordu → migration bitene kadar menü hatası riski.
- **Root cause:** Test/migration zincirinde FK var (`constrained()->cascadeOnDelete()`),
  ama 2026-09-15 restore olayından sonra canlı `visits` tablosunda `visitor_id` üzerinde
  FK yok (yalnızca `store_id`/`table_id` FK'leri var). Postgres DDL transaction'da
  olduğu için hata sonrası kolon eklenmemişti (doğrulandı, kısmi durum yok).
- **Fix:** Migration `Schema::getForeignKeys('visits')` ile FK'nın varlığına bakar,
  varsa düşürüp `nullOnDelete` ile geri koyar, yoksa eklemez; kolonu nullable yapar.
  Prune artık FK'nın `ON DELETE SET NULL`'üne güvenmez: anonim visitor'ları silmeden
  önce bağlı `visits.visitor_id`'yi kendisi NULL'lar.
- **Ders:** Şema varsayımı yapan migration'ları canlıda çalıştırmadan önce canlı şemayı
  (`pg_constraint`) kontrol et; test DB canlı şemayla birebir aynı olmayabilir.
- **Affects:** `2026_09_21_100000_add_is_anonymous_to_visitors_table.php`, `PruneAnalytics.php`
- **Supersedes:** none

### 2026-09-21 Gotcha: Cache'ler test ve yeni route'u bozdu; `config:clear` yerine env yöntemi kullanılmalıydı
- **Symptom:** (1) `/gizlilik` testte 404 — route cache yeni route'u görmüyordu.
  (2) Sonra `php artisan test` `TestCase` korumasıyla "Refusing to run tests against
  database qr_menu_db" hatası verdi — `bootstrap/cache/config.php` prod DB'yi
  gösteriyordu (koruma tam da bunu yakaladı, veri silinmedi).
- **Ne yapıldı:** `route:cache` yenilendi; `config:clear` ile test koşuldu, sonra
  `config:cache` geri kuruldu (`APP_ENV=production`). Kısa süre config cache'siz kalındı.
- **Doğrusu (2026-09-15 kaydı):** cache'i silmeden `APP_CONFIG_CACHE=/nonexistent/c.php
  APP_ROUTES_CACHE=/nonexistent/r.php APP_EVENTS_CACHE=/nonexistent/e.php php artisan test`.
  Ayrıca yeni route/config ekleyen her değişiklikten sonra canlıda `route:cache`/
  `config:cache` yenilenmeli, yoksa yeni route 404 verir.
- **Test gotcha'sı:** `qr_consent` şifrelenmeyen çerez; testlerde `withCookie` DEĞİL
  `withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE,'1')` kullanılır. Onaylı akışı
  test eden her `TrackVisitor` testi bunu ilk istekte de göndermeli (yoksa ziyaret
  anonim açılır, ikinci istekte onaylı visitor'a geçince ikinci ziyaret oluşur).
- **Affects:** tests/Feature/{TrackVisitorMiddlewareTest,TrackingHitValidationTest,
  GoogleReviewInteractionTest,GuestMessageTableLinkTest}.php

### 2026-09-22 Decision: Poster slayt "Ana Başlık"ı `snapshot` ve `photo`'da opsiyonel
- **Chose:** `PosterResource` slayt başlığı yalnızca `welcome`/`story`'de zorunlu.
  Boş bırakılınca `photo`'da posterin admin adı (yalnızca alt metin), `snapshot`'ta
  boş string saklanır; `SnapshotStack.jsx` başlığı yalnızca doluysa çizer. Repeater
  satır etiketi boş başlıkta "Fotoğraf".
- **Why:** Kullanıcı "şipşak yığında ana başlık yazmak zorunda olmamalıyım" dedi. Yalnızca
  `required()` kaldırmak yetmezdi: mevcut `dehydrateStateUsing` boşu posterin admin-only
  "Poster Adı"na düşürüyordu; şipşak kartı başlığı ekranda çizdiği için bu iç ad
  müşteriye görünecekti (yakalandı, düzeltildi). `poster_slides.title` NOT NULL olduğu
  için NULL değil boş string seçildi.
- **Doğrulama:** 109 test geçti; tarayıcıda/telefonda **görsel olarak denenmedi**.
- **Affects:** `PosterResource.php`, `Posters/SnapshotStack.jsx`, business_logic.md → Poster sistemi
- **Supersedes:** none

### 2026-09-28 Fix (bulgu, kod düzeltmesi yok): Gemini API 503/timeout veriyor — hata bizim tarafta değil
- **Symptom:** Kullanıcı "Spotify bağlantısı mı koptu, Telegram botu mu şarkı
  önermeyi kesti, yoksa Gemini'de mi sorun var" diye sordu.
- **Root cause:** Spotify (arama + now-playing çalışıyor, doğrulandı) ve
  Telegram (`getMe` yanıt veriyor, `qr-menu-telegram` servisi ayakta, kuyrukta
  bekleyen/başarısız iş yok) sağlıklı. Sorun Google Gemini
  (`gemini-3.5-flash-lite`): 2026-09-28 ~19:59'dan beri sık `503 UNAVAILABLE
  (high demand)` ve 30 sn timeout — ücretsiz kotada Google tarafı yoğunluk,
  bizim hatamız değil. Gemini düşünce `SongRequestDetector` `null` dönüyor,
  mesaj Telegram'a butonsuz düz metin olarak gidiyor (öneri "kesilmiş" gibi
  görünüyor ama aslında algılama başarısız oluyor).
- **Önerilen ama UYGULANMAYAN fix:** (1) Gemini hatasında kısa/emoji'siz
  mesajı ham metinle Spotify'da arayıp yine buton göndermek (yedek yol),
  (2) timeout 30→10 sn + 503'te bir kez retry.
- **Affects:** current_task.md → Sırada #1; `app/Services/SongRequestDetector.php`
- **Supersedes:** none

### 2026-09-28 Decision: "Ses Ver" formu geçici olarak UI'dan kapatıldı; üyeliğe bağlanacak (tasarım açık)
- **Context:** Kullanıcı "insanlar günde 2'den fazla yazabiliyor" dedi.
  İncelendi: `RateLimiter::for('guest-message')` (çerez başına 2/gün + IP
  başına 20/saat) canlı route'ta doğru çalışıyor — 4 art arda istekte 3. ve
  4.'sü 429 döndü (hem çerezli hem çerezsiz senaryoda denendi). Son 30 günün
  gerçek verisinde çerez/IP başına günde 2'yi aşan **hiçbir** kayıt yok.
  Bugün 5 numaralı masadan aynı gece 5 ayrı ziyaretçi kimliği geldi (her
  biri tam 2 mesaj, farklı fingerprint, farklı saatlerde doğmuş) — muhtemelen
  aynı masadaki farklı telefonlar, tek kişinin çerezi silip tekrar yazdığına
  dair kanıt yok. Açıklandı: limit çereze bağlı olduğu için biri çerezini
  silip/gizli sekme açıp yeni "misafir" olarak 2 hak daha alabilir; sunucu bu
  iki kimliğin aynı kişi olduğunu bilemez.
- **Chose:** Kullanıcı ikna olmadı ve **kimliği çereze değil bir üyeliğe/hesaba
  bağlama** yönünde ilerlemek istedi (tasarımı henüz yok, yeni sohbette
  konuşulacak). O ara adım olarak Ses Ver formu UI'dan kapatıldı:
  `MenuInteractionDrawer.jsx` → `const SES_VER_ENABLED = false;`. Sekme
  görünür kalır (kullanıcı özellikle istedi — "sadece yazılamasın"), textarea
  + gönder butonu disabled/gri, üstte samimi bir uyarı ("Yakında daha iyi
  çalışacak. Biraz güncelleme yapmamız gerekiyor.", ilk taslak daha resmi/
  büyük harfliydi, kullanıcı isteğiyle yumuşatıldı). Google review popup'ının
  düşük puana yönlendirdiği "Ses Ver" sekmesi de aynı uyarıyı gösteriyor
  (ayrıca ele alınmadı, popup akışı değiştirilmedi).
- **Bilinçli eksik:** Sunucu tarafı `/api/{slug}/message` endpoint'i
  KAPATILMADI — yalnızca UI'daki form devre dışı. Üyelik tasarımı netleşince
  bu da gözden geçirilmeli.
- **Affects:** current_task.md → Şu An + Sırada #0/#3;
  `resources/js/Components/MenuInteractionDrawer.jsx`
- **Supersedes:** none (2026-09-15 "Sesverin limiti ziyaretçi çerezinde"
  kararı geçersiz kılınmadı, henüz üyelik tasarımı yok — o karar hâlâ
  kod olarak duruyor, yalnızca form kapalı)

### 2026-09-28 Decision: Kimliksiz üyelik — Google One Tap + rumuz (tasarım netleşti, kod yok)
- **KISMEN SUPERSEDED → "2026-09-28 Üyelikte kimlik bilgisi saklanır (seçenek B)"** —
  madde 2 (kimlik saklanmaz) ve 10 (güven metni) geçersiz; diğerleri geçerli.
- **Amaç (kullanıcının sözleriyle):** İnsanlara "kendileri olabilecekleri bir alan"
  sağlamak, güven kazanmak ve rumuzla aidiyet aşılamak. Mekânda zaten müdavim
  kültürü var: bazı müşterilere isim takılıyor ve SambaPOS'ta masa yerine o
  isimle adisyon açılıyor. Rumuz sistemi bu kültürün dijital hali.
- **Chose:**
  1. **Giriş: yalnızca Google One Tap** (sayfadan çıkmadan tek dokunuş; One Tap
     çıkmazsa yedek "Google ile giriş" butonu). Socialite gerekmez, ID token
     sunucuda doğrulanır. **Apple yok** (Developer hesabı yok, 99 $/yıl).
     **Telefon/SMS sonra, ikinci seçenek olarak** eklenecek — tablo buna hazır tasarlanmalı.
  2. **Kimlik saklanmaz:** Google'dan gelen ad/e-posta/fotoğraf DB'ye yazılmaz.
     Yalnızca `sub`'ın HMAC'i saklanır (ayrı bir pepper; `app.key` değil, rotasyonda
     eşleşme kırılmasın). Admin dahil kimse gerçek kimliği bilemez — bilinçli.
  3. **Rumuz:** İlk girişten sonra seçilir, kutuda hazır rastgele öneri gelir.
     **Tüm şubelerde benzersiz** (tek hesap; büyük/küçük harf duyarsız), 3-20
     karakter, emoji/boşluk/Türkçe serbest; küfür + yasaklı kelime listesi
     ("personel", "admin", mekân adları); günde en fazla 1 değişiklik.
  4. **Müdavim rumuzları:** Admin bilinen isimleri **önceden ayırabilir** ve
     üye olan müdavime **atayabilir**; rumuzu zorla değiştirebilir.
  5. **Üyelik isteyen özellikler:** Ses Ver, ürün beğenisi (❤️), anket. Menü ve
     fiyatlar her zaman açık. Şarkı 👍/👎 bu listede YOK (kullanıcı saymadı).
  6. **Giriş zamanı:** Menü açılırken değil; kişi bu özelliklerden birine
     dokunduğunda. Giriş bitince bekleyen işlem otomatik tamamlanır.
  7. **Oturum:** Kişi çıkış yapana kadar açık (çekmecede "Çıkış yap").
  8. **Rumuz görünür:** Telegram mesajında rumuz; "Şimdi çalıyor" alanında
     "Bu şarkıyı ___ istedi". Telegram'da "🚫 Engelle" + sessiz ban (engelli kişi
     "alındı" görür, istek gitmez). Engel hesaba bağlı, rumuz değişse de kalır.
  9. **Limit:** Üye başına günde 2 Ses Ver isteği (şimdilik değişmiyor). **Masa
     limiti yok** — kullanıcı: "bir masadan 10 istek sorun değil, her şey net olacak".
  10. Giriş kutusunda açık güven metni: "Adını, e-postanı saklamıyoruz. Sadece
      seçtiğin rumuzu görürüz."
- **Sonraya bırakılanlar:** profil rozeti (ziyaret/çalan şarkı sayısı), haftanın
  DJ'i, gönüllü kişisel bilgi karşılığı ödüller (ayrı açık rıza, silinebilir),
  telefonla giriş, SambaPOS adisyon adı ↔ rumuz eşleştirmesi.
- **En sona:** `/gizlilik` güncellemesi + `/api/{slug}/message`'ın üye olmayanlara
  401 dönmesi.
- **Affects:** current_task.md → Sırada #0; `MenuInteractionDrawer.jsx`
  (`SES_VER_ENABLED`), `routes/web.php`, `AppServiceProvider` (guest-message limiter),
  like/poll controller'ları, `NowPlayingPeek.jsx`, Telegram bildirimleri.
- **Supersedes:** 2026-09-15 "Sesverin limiti ziyaretçi çerezinde" kararı, Ses Ver
  için (üyelik devreye girince limit anahtarı hesap olacak).

### 2026-09-28 Decision: Üyelikte kimlik bilgisi saklanır (seçenek B)
- **Chose:** Google ile girenin **adı ve e-postası** saklanır; telefonla girenin
  (sonraki aşama) **numarası** saklanır. Bu bilgileri **yalnızca admin** görür.
  Herkese görünen isim yine **rumuz** (Telegram, "Bu şarkıyı ___ istedi").
  Google `sub` düz saklanır (hash'e gerek kalmadı).
- **Alternatifler (konuşuldu, seçilmedi):** A = hiçbir şey saklanmaz (önceki
  karar); C = girişte "adımı/e-postamı paylaş" kutucuğu ile gönüllü saklama
  (Claude'un önerisiydi). Kullanıcıya telefon numarasının da kimlik bilgisi
  olduğu ve ileride "bilgini paylaş → ödül" teşvikinin zayıflayacağı söylendi;
  kullanıcı B'yi seçti.
- **Sonuçları:**
  - Güven metni değişir: "Rumuzun herkese görünür; adın ve e-postan yalnızca
    işletmede kalır, kimseyle paylaşılmaz."
  - **`/gizlilik` güncellemesi artık "en son" değil, üyelikle aynı anda canlıya
    çıkmalı** (KVKK: veri toplanırken aydınlatma yapılmalı).
  - E-postaya kampanya göndermek istenirse ayrı açık rıza + İYS gerekir; şu an
    yalnızca saklanıyor.
- **Affects:** decisions.md "2026-09-28 Kimliksiz üyelik" (madde 2 ve 10);
  current_task.md → Sırada #0
- **Supersedes:** "2026-09-28 Kimliksiz üyelik" (kısmen: madde 2 ve 10)

### 2026-09-28 Decision: Profiller tamamen özel — kimse kimsenin profilini göremez
- **Chose:** Üye profili (henüz yok) yalnızca sahibine görünür. Başka bir üyenin profiline giden hiçbir
  yol olmayacak ("Bu şarkıyı ___ istedi" etiketi dokunulabilir/link olmayacak). Herkese açık kalan tek şey
  rumuzun kendisi (Telegram + "istedi" etiketi), bu değişmedi.
- **Why:** Kullanıcı kararı. Claude'un önerisi de ilk sürümde özel profildi; herkese açık profilin
  "kim ne zaman geliyor" gözetim hissi yaratma riski konuşuldu.
- **Affects:** docs/PLAN-membership.md §6 (profil rozeti sonraya); ileride rozetler/"haftanın DJ'i" gibi
  özellikler başka üyenin geçmişini göstermemeli.
- **Supersedes:** none

### 2026-09-28 Decision: Giriş kutusunda güven/gizlilik metni yok
- **Chose:** LoginSheet'teki "Rumuzun herkese görünür. Adın ve e-postan yalnızca işletmede kalır… Detaylar"
  kutusu kaldırıldı (kullanıcı isteği, test sırasında). Kutuda yalnızca kısa açıklama + Google butonu kalır.
- **Not:** KVKK aydınlatması veri toplanırken yapılmalı; `/gizlilik` sayfası üyelik satırlarını yine içeriyor,
  ama giriş anında ona link yok. Kullanıcıya küçük bir "Gizlilik" linki seçeneği sunuldu.
- **Supersedes:** "2026-09-28 Kimliksiz üyelik" madde 10 / "seçenek B" kaydındaki güven metni.

### 2026-10-17 Decision: Üyelik KVKK düzenlemesi — saklama, veri sorumlusu, giriş linki
- **Chose:**
  1. Giriş kutusunun altına küçük "Gizlilik" linki (KVKK md. 10, veri alınırken aydınlatma). Metin yok, tek kelime.
  2. **Hareketsiz hesaplar silinmez** (kullanıcı kararı): saklama "hesap silinene kadar" kalır; silme yalnızca
     kişinin kendisi ("Profilim → Hesabımı sil") veya admin ile.
  3. **Üyelik verisinin veri sorumlusu Crash Turizm ve Gıda San. ve Tic. LTD ŞTİ**; hesap Görükle+Floyd'da ortak.
     `/gizlilik` üyelik satırında yazıyor.
  4. **Telegram konusu KVKK işinde açılmayacak** (kullanıcı: "telegram işini hiç karıştırma"). Yurt dışı aktarım /
     standart sözleşme meselesinde Telegram önerilmez, metindeki mevcut Telegram satırlarına dokunulmaz.
- **Why:** Kullanıcı: KVKK yalnızca topluluklar için değil, Ses Ver'e yazmak için üye olan herkes için gerekli.
- **Açık:** VERBİS muafiyeti kontrolü ve `backups/` içindeki DB yedeklerinin saklama süresi konuşulmadı.
- **Supersedes:** none

### 2026-10-17 Decision: Girişte "Aydınlatma Metni'ni okudum" kutucuğu (okundu beyanı, rıza değil)
- **Chose:** Google girişi (buton + One Tap) kutucuk işaretlenmeden açılmaz; link `/gizlilik#uyelik` yeni sekmede.
  Sunucu `notice_accepted` olmadan girişi 422 ile reddeder; her girişte `members.privacy_notice_at` +
  `privacy_notice_version` (`config('members.privacy_notice_version')`, şu an `2026-10-17`) yazılır — kanıt.
  Metin değişince sürüm artırılmalı.
- **Why:** Kullanıcı istedi. Metin bilinçli olarak "okudum" (onaylıyorum/rıza değil): üyeliğin hukuki sebebi
  sözleşmenin ifası; aydınlatma ile açık rızayı tek kutucukta birleştirmek KVKK Kurulu'na göre yanıltıcı.
  Açık rıza kutucuğu yalnızca ileride (topluluk liderinin veri görmesi, kampanya iletisi) ayrıca gerekecek.
- **Supersedes:** "2026-10-17 Üyelik KVKK düzenlemesi" madde 1 (küçük "Gizlilik" linki → kutucuk içindeki link).

### 2026-10-17 Decision: Üyelik herkese açıldı (MEMBERS_ENFORCE=true)
- **Chose:** 18:20'de `.env` → `MEMBERS_ENFORCE=true` + `config:cache` (kullanıcı: "üyeliği herkese aç").
  Ses Ver açık; Ses Ver/beğeni/anket üyelik ister; `/gizlilik` üyelik metinleri herkese görünür.
  Canlı doğrulama: iki şubede `membership.enabled=true`, girişsiz mesaj 401, log temiz.
- **Geri alma:** `MEMBERS_ENFORCE=false` + `php artisan config:cache`. Yedek: `backups/pre_enforce_20261017_182038/` (env, cache, db.dump).
- **Test durumu:** Kullanıcı açmadan önce test modunda giriş + rumuz + 1 Ses Ver denedi ("Sosa"); kutucuklu
  giriş, engelleme, "istedi" etiketi ve Instagram içi tarayıcı canlıda gerçek telefonda denenmedi.
- **Supersedes:** none

### 2026-11-06 Decision: Dart skor modülü — oda kur/katıl, ok ok kayıt, sunucu otoriter (plan yazıldı, kod yok)
- **Chose:** Floyd'a dart skor tutucu. Tek cihaz modu **yok**: yalnızca oda kur / odaya katıl (4 haneli kod),
  herkes kendi telefonundan sırası gelince kendi okunu girer. Giriş: önce sayı, sonra Tek/Double/Triple (Bull:
  25/50, Iska doğrudan). Her ok `dart_throws`'ta ayrı kayıt; skor/bust/çıkış kayıtların `DartEngine` ile
  baştan oynatılmasından türer. Senkron: WebSocket yok, ~2 sn yoklama. Şube bayrağı `stores.show_darts`.
  Misafir katılabilir (istatistiği tutulmaz). Yalnızca **bitmiş** maç (≥2 farklı üye) kayda geçer; kurucu
  bitirirse/zaman aşımı/herkes ayrılırsa maç yarım sayılır ve hiçbir sayaca işlemez ("en düşük kalan kazanır"
  kuralı bilinçli olarak yok). Rakip bazlı kaça kaç yalnızca 2 kişilik maçlardan. Tek leg.
- **Why:** Kullanıcı kararları (oda modeli, ok ok kayıt, bırakılan maç kuralları). Yarım maçı saymamak liderlik/
  profil şişirmesini önler. Profil görünümü mevcut "Profiller tamamen özel" kararına uyar (yalnızca sahibine).
- **Affects:** `docs/PLAN-darts.md` (tam plan), `docs/PLAN-darts-prototype.html` (etkileşimli taslak);
  ileride `MenuInteractionDrawer.jsx` (Floyd'da Anket → Dart sekmesi), `ProfileService`, `/gizlilik`,
  `MemberController::destroy` (koltuk adı "Eski üye").
- **Sonraya bırakılanlar:** liderlik tablosu, Cricket, herkese açık profil, admin maç listesi, çoklu leg, QR görseli, oyuncu atma.
- **Supersedes:** none

### 2026-11-06 Decision: Dart yalnızca üyelere açık (misafir akışı kaldırıldı)
- **Chose:** Oda kurmak ve odaya katılmak için giriş + rumuz gerekir (Ses Ver gibi). Girişsiz biri düğmeye dokununca
  mevcut Google girişi açılır, sonra işlem kendiliğinden sürer. Sunucuda `EnsureDartsEnabled` (bayrak kapalıysa 404)
  + `EnsureMember` (401/403) oda kurma/katılma rotalarında; banlı üye 403. Misafir yolu yalnızca üyelik kapalıyken
  (geri alma durumu) yedek; o durumda hiçbir şey kayda geçmez. Arayüzde "Üye" rozeti kalktı, yalnızca misafir işaretlenir.
- **Why:** Kullanıcı önerisi, Claude onayladı: misafir ad taklidi/çakışma kontrollerini, "≥2 üye" belirsizliğini ve hile
  yüzeyini kaldırır, dart'ı üyelik büyütmenin sebebi yapar; mevcut kapılarla tutarlı. Bedel: masadaki biri giriş yapmak
  istemezse oynayamaz (P5 telefon testinde gözlenecek).
- **Affects:** `docs/PLAN-darts.md` (revizyon notu), `DartMatchController`, `routes/web.php`, `EnsureDartsEnabled`,
  `DartHome.jsx`, `ui.jsx` (Badge), `useDartMatch.js` (üye hatasında giriş akışı), `/gizlilik` dart satırı, testler.
- **Supersedes:** "2026-11-06 Decision: Dart skor modülü" içindeki "Misafir katılabilir" maddesi.

### 2026-12-06 Decision: Yönetici MCP sunucusu (Claude ile menü yönetimi) — kod yazıldı, canlıda KAPALI
- **Chose:** `laravel/mcp` + Sanctum (manuel, `install:api` yok). Uç nokta `POST /mcp/admin`, `routes/ai.php`'de ve
  `MCP_ADMIN_ENABLED` (varsayılan false) arkasında: bayrak kapalıyken rota hiç kayıtlı olmaz (404). Yalnızca
  `mcp:token <email>` ile üretilen `mcp:admin` yetkili token + `MCP_ADMIN_EMAILS` allowlist'i (canAccessPanel herkese true
  olduğu için panel girişi kanıt sayılmaz). Araçlar: 6 okuma + `set_product_status`, `set_price`, `bulk_adjust_price`,
  `revert_change`. Yazma = iki adım (önizleme → 10 dk, tek kullanımlık `confirmation_token`), veri arada değişirse reddedilir,
  her apply/revert tek transaction + `mcp_audit_logs`. Hiçbir araç kayıt SİLMEZ; pasifleştirme `is_active=false`.
  Durum = mağaza pivotu (`store_products.is_active`); global `products.is_active` menüde filtrelenmediği için DEĞİŞTİRİLMEZ.
- **Why:** Yönetici Filament'e girmeden fiyat/pasif işlerini Claude'dan yapsın; canlı sunucuda geri alınabilirlik ve denetim şart.
- **Affects:** `docs/PLAN-admin-mcp.md`, `app/Mcp/*`, `app/Services/Mcp/*`, `config/mcp_admin.php`, `routes/ai.php`,
  `User` (HasApiTokens), iki yeni migration (`personal_access_tokens`, `mcp_audit_logs` — henüz ÇALIŞTIRILMADI).
- **Sınırlama / sonraya:** Bearer token yalnızca Claude Code gibi özel header destekleyen istemcilerde çalışır; claude.ai/mobil
  connector OAuth ister (Faz 2: Passport + `Mcp::oauthRoutes()`). Kampanya/poster/anket/ürün oluşturma-silme kapsam dışı.
  Bulgu: kampanya galerisi (MenuService) pivot `is_active`'ini filtrelemiyor — pasif ürün kampanya sekmesinde görünebilir.
- **Supersedes:** none

### 2026-12-06 Decision: Admin MCP kimlik doğrulaması OAuth (Passport) — Bearer token yedek olarak kaldı
- **Chose:** claude.ai/mobil connector çalışsın diye `laravel/passport` ile OAuth (Mcp::oauthRoutes + /oauth/authorize|token|register).
  Yönetici = Filament panel kullanıcısı (`User::canAccessPanel`); `MCP_ADMIN_EMAILS` artık opsiyonel kısıt (boşsa tüm panel kullanıcıları).
  Girişsiz kullanıcı `/mcp/login` -> `/admin/login`, girişten sonra OAuth onay ekranına döner (Türkçe, Onayla/Reddet).
  Sanctum `mcp:token` yolu Claude Code için YEDEK olarak korundu (`auth:sanctum,api`). Tüm OAuth/MCP rotaları `MCP_ADMIN_ENABLED` arkasında
  (Passport rotaları `Passport::ignoreRoutes()` ile kapatılıp `routes/ai.php`'de yüklenir). Migration/`passport:keys` kullanıcı adımı.
- **Why:** Kullanıcı kararı (ERP'deki MCP gibi). Bearer-header claude.ai/mobilde çalışmıyordu.
- **Affects:** `routes/ai.php`, `config/auth.php` (`api` guard), `AppServiceProvider::register`, `EnsureMcpAdmin`, `EnsureMcpPanelUser`, `McpAccess`, `config/mcp_admin.php`, `resources/views/mcp/authorize.blade.php`, 5 `oauth_*` migration.
- **Supersedes:** "2026-12-06 Decision: Yönetici MCP sunucusu" içindeki "yalnızca Sanctum bearer + zorunlu MCP_ADMIN_EMAILS allowlist" ve "OAuth Faz 2" maddeleri.
