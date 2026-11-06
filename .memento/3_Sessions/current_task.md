# Current Task

## Şu An / Now

**"Ses Ver" formu UI'dan kapatıldı, canlıda** — kullanıcı üyelik sistemine
bağlamak istiyor, o karar **yeni bir sohbette** konuşulacak (bu oturumda
henüz tasarlanmadı, sadece niyet belirtildi).
- `MenuInteractionDrawer.jsx` başında `const SES_VER_ENABLED = false;`. Sekme
  görünür kalır, textarea + gönder butonu kilitli/gri, üstte siyah/altın
  kutuda "Yakında daha iyi çalışacak. Biraz güncelleme yapmamız gerekiyor."
  (kullanıcı isteğiyle daha samimi metne çevrildi, ilk halinde büyük harf ve
  "kısa süreliğine devre dışı" vardı). Geri açmak: bayrağı `true` yap + `npm
  run build`.
- **Sunucu tarafı endpoint kapatılmadı** — `/api/{slug}/message` hâlâ açık;
  eski sekmesi açık kalan biri veya doğrudan istek atan biri yine mesaj
  gönderebilir. Üyelik kararı konuşulurken bu da ele alınmalı.
- **Neden kapatıldı:** Kullanıcı "2'den fazla yazabiliyorlar" dedi. İncelendi:
  kod (`RateLimiter::for('guest-message')`, çerez+IP) doğru çalışıyor —
  gerçek route'a canlı 4 istek atıldı, 3. ve 4.'sü 429 döndü hem çerezli hem
  çerezsiz senaryoda. Son 30 günün gerçek verisinde çerez/IP başına günde
  2'yi aşan tek bir kayıt yok. 5 numaralı masadan aynı gece 5 farklı ziyaretçi
  kimliği (her biri 2 mesaj, farklı fingerprint) geldi — muhtemelen aynı
  masadaki farklı telefonlar, ama kullanıcı ikna olmadı ve **üyelik tabanlı
  bir çözüme geçmeye karar verdi** (limiti kimliğe/çereze değil, hesaba
  bağlamak). Bkz. decisions.md "2026-09-28 Fix (bulgu, aksiyon yok)".
- **Ayrıca bu oturumda incelendi, henüz düzeltilmedi:** Gemini
  (`gemini-3.5-flash-lite`) 2026-09-28 ~19:59'dan beri sık sık `503
  UNAVAILABLE` ve 30 sn timeout veriyor (Google tarafı yoğunluk, bizim
  hatamız değil). Bu süre boyunca Gemini hata verdiği şarkı istekleri
  butonsuz düz mesaj olarak Telegram'a gidiyor. Önerilen ama **uygulanmayan**
  iki iyileştirme: (1) Gemini hata verirse kısa/emoji'siz mesajları ham
  metinle Spotify'da arayıp yine buton göndermek, (2) timeout'u 30→10 sn'ye
  çekip 503'te bir kez retry. Spotify ve Telegram bot'u bu sırada test edildi,
  ikisi de sağlıklı.

**Çerez onayı + anonim analitik + /gizlilik sayfası yazıldı ve CANLIDA** (bu projede
ayrı deploy yok; migration çalıştırıldı, `npm run build` ve `route:cache`/`config:cache`
yenilendi) — ama **commitlenmedi**. Detay `decisions.md` (2026-09-21 kayıtları) ve
`business_logic.md` → "Ziyaretçi takibi ve çerez onayı".

- **Kimlik ayrımı:** `qr_menu_visitor_id` = fonksiyonel ID (oy/beğeni/anket/review/
  mesaj limiti, her zaman set). Analitik yalnızca `qr_consent=1` ile o kimliğe bağlanır
  (IP/UA + parmak izi + dönen ziyaretçi); onaysızsa ziyaret günlük tuzlu hash'li
  **anonim visitor**'a (`is_anonymous`, IP/UA/parmak izi yok) bağlanır, 15 gün sonra
  silinir. Parmak izi onaysız hesaplanmaz, sunucu 204 ile yok sayar.
- **Banner** (`ConsentBanner.jsx`): kısa metin + "Detaylar" → `/gizlilik`; Reddet/Kabul
  eşit ağırlıkta. Kabul kalıcı (6 ay) ve sayfayı **yeniler**; **Reddet kaydedilmez,
  her yüklemede yeniden sorulur** (kullanıcı kararı; nag riski konuşuldu).
- **/gizlilik** (`privacy.blade.php`): iki veri sorumlusu sabit yazıldı (Görükle→Crash
  Turizm…, Floyd→Kot Kafe…, `crashtheroof16@gmail.com`).
- **Canlı DB:** `2026_09_21_100000_add_is_anonymous_to_visitors_table` `Ran`
  (canlıda `visits.visitor_id` FK'sı yoktu, migration FK-bağımsız yapıldı).
- **Poster:** slayt "Ana Başlık" artık `snapshot`/`photo`'da zorunlu değil; boş şipşak
  kartı başlıksız çizilir (2026-09-22). Tam pakette 109 test geçti; `ProductCreateTest`
  bu işlerden bağımsız olarak HEAD'de de kırık.

### ⚠️ Commitlenmemiş çalışma ağacı (karışık — commit'ten önce dosya dosya ayır)
**Bu oturumun (çerez onayı) dosyaları:** `TrackVisitor.php`, `TrackingController.php`,
`bootstrap/app.php`, `config/analytics.php`, `PruneAnalytics.php`,
`ReturningVisitorStat.php`, `VisitorSourcesTable.php`, `useTracking.js`,
`ConsentBanner.jsx`, `privacy.blade.php`, migration `2026_09_21_100000_…`,
`routes/web.php` (`/gizlilik`), `tests/Feature/{PrivacyPageTest,TrackVisitorMiddlewareTest,
TrackingHitValidationTest,GoogleReviewInteractionTest,GuestMessageTableLinkTest,
PruneAnalyticsTest}.php`; poster: `PosterResource.php` (başlık) + `SnapshotStack.jsx`;
`Menu/Index.jsx` (banner mount — dosyada başkalarının değişikliği de var).
**Kullanıcının/başka oturumların (Claude bu oturumda dokunmadı):**
- Şube bazlı poster (`poster_store`; `Poster.php`, `PosterResource.php`, migration —
  canlıda `Ran`, `PosterStoreScopeTest`), tütün uyarısı şeridi (`TobaccoNoticeBar.jsx`,
  `stores` migration'ı `Ran`, `MenuController`, `StoreForm`, `app.css`), `CampaignResource`/
  `ProductForm` (ImageOptimizer; `ProductCreateTest` kırığının muhtemel kaynağı),
  `BehaviorDashboard` + `DrawerOpenStat`.
- **Şarkı oyları (👍/👎)** işi: `SongVoteController`, `SongVote`, `SongVoteService`,
  `SendSongDislikeAlert`, `SongVoteTable`, `config/songs.php`, migration
  `2026_09_21_120000_create_song_votes_table`, `SpotifyService`, `NowPlayingPeek`,
  `MenuInteractionDrawer`, `AppServiceProvider` (memory'ye göre Faz 1 canlı).
  `privacy.blade.php`'ye şarkı oyu satırı da o oturumdan.
- **Ses Ver'i UI'dan kapatma** (bu oturum, 2026-09-28, canlıda, commitlenmedi):
  aynı `MenuInteractionDrawer.jsx` dosyasında `SES_VER_ENABLED = false` +
  uyarı metni — yukarıdaki şarkı oyu değişiklikleriyle aynı dosyada, commit
  ayrımı yaparken bu ikisi birbirinden de ayrılmalı.

### Önceki iş: poster sistemi ve analitik planları
Poster genişletmesi **tamamlandı ve canlıda** (`docs/PLAN-poster-types.md`, commit'ler
`3eb1fde` … `e5b3752`; 4 tip, sıklık, haftalık takvim, Poster Hunisi). Analytics
insights Commit #1-8 canlıda (`docs/PLAN-analytics-insights.md`). Bu projede ayrı
deploy yok: `/var/www/qr-menu` doğrudan serve ediliyor, her commit/dosya değişikliği
anında canlıda (frontend için `npm run build`; DB migration'ları ayrı manuel adım;
yeni route/config sonrası `route:cache`/`config:cache` yenilenmeli).

**Kalıcı kural (tech_stack.md'de):** ayrı dev/prod DB yok — `qr_menu_db` =
production. `tinker`/`psql`/migration öncesi bağlı DB açıkça teyit edilir,
migration öncesi yedek alınır. Testi `APP_CONFIG_CACHE=/nonexistent/c.php
APP_ROUTES_CACHE=/nonexistent/r.php APP_EVENTS_CACHE=/nonexistent/e.php php artisan test`
ile koş (cache'i silme). (2026-09-15'te bu kuralın ihlali production'ı bozmuştu.)

## Sırada / Next
0a. **Dart skor modülü (2026-11-06, plan hazır, kod yok):** `docs/PLAN-darts.md` sıfırdan bir oturumda uygulanacak
   (taslak: `docs/PLAN-darts-prototype.html`). Karar kaydı: decisions.md 2026-11-06. Bayrak kapalı gelir; Floyd'da açmadan
   önce iki gerçek telefonla elle test (planın §10'u).
0. **Üyelik HERKESE AÇIK (2026-10-17 18:20, `MEMBERS_ENFORCE=true`).** Kod commitlenmedi. Plan/notlar:
   `docs/PLAN-membership.md`; kararlar: decisions.md 2026-09-28 … 2026-10-17. Sıradaki: gerçek kullanımı izlemek
   (Üyeler sayfası, log), kutucuklu giriş/engelleme/"istedi" etiketini telefonda denemek, commit ayrımı
   (`routes/web.php`, `AppServiceProvider`, `MenuInteractionDrawer.jsx`, `SpotifyService`, `MenuController`
   şarkı-oyu işiyle karışık). Test modu anahtarı `.env`'de duruyor (artık etkisiz; istenirse silinir).
   Testler: `APP_CONFIG_CACHE=<yok> APP_ROUTES_CACHE=<yok> php artisan test`.
1. **Gemini 503/timeout dayanıklılığı (önerildi, onay bekliyor):** yedek yol
   (Gemini düşerse ham metinle Spotify araması + buton) ve timeout/retry
   ayarı. Kullanıcıya sunuldu, henüz "yap" denmedi.
2. **Çerez onayı akışını tarayıcıda/telefonda elle denemek** — banner görünümü, Kabul
   sonrası yenileme, Reddet sonrası yeniden sorma, oy/beğeni/2 mesaj limiti onaysızken
   çalışıyor mu, `/gizlilik` mobilde okunuyor mu. Yalnızca otomatik testler koştu.
3. **Çerez/poster/analitik/Ses Ver kapatma işlerini commitlemek** — yukarıdaki karışık ağaçtan
   yalnızca bu oturumun dosyalarını ayrı commit'e almak; kullanıcının ve şarkı oyu
   işlerini karıştırmadan. Önce `ProductCreateTest` düzeltmesi (HEAD'de kırık).
4. **/gizlilik metnini avukat/KVKK danışmanına okutmak**; saklama süreleri
   (180/90/15 gün, 6 ay) değişirse sayfayı güncellemek.
4. **Kabul'da sayfa yenilemesini kaldırmak (opsiyonel):** yenilemesiz akış için
   endpoint + `useTracking` yeniden tetikleme + test gerekir; kullanıcıya soruldu,
   cevaplanmadı — şimdilik yenileme duruyor.
5. **Gerçek poster oluşturup telefondan bakmak** — story/şipşak/fotoğraf, sıklık ve
   takvim gerçek cihazda denenmedi; başlıksız şipşak kartı da görsel test edilmedi.
6. Kullanıcının bekleyen işleri (şube bazlı poster, tütün uyarısı) commitlenince:
   `PosterFunnelTable` şube filtresi ile uyumu, plan §7-3 güncellemesi.
7. **Olası genişlemeler (istenirse):** günlere göre farklı saat aralığı, fotoğraf
   tipinde link/CTA, Story'de arkada menü.
8. **Analytics insights Commit #9** — 2-3 gün gözlem + §8 tam sıfırlama (TRUNCATE
   CASCADE, `guest_messages`+`song_requests` korunur). **Otomatik/loop içinde
   çalıştırılmayacak** — kullanıcı kendisi "sıfırla" demeli. (Not: poster olayları
   ve artık anonim visitor'lar da `interactions`/`visitors`'ta; sıfırlama onları da siler.)
9. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması (login
   gerektiği için Claude yapamıyor) — onaysız trafik anonim akınca sayılar (özellikle
   "Tekil Ziyaretçi", dönen ziyaretçi) değişecek, yorumlanırken akılda tutulmalı.
10. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir (artık yalnızca
    onaylılarda çalışıyor) — ayrı karar.
11. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de doğrulandı).
12. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
13. Devreden eski sorular: kampanya çakışma kuralı, `CampaignType::COLLECTIVE`'in
    README'de eksik olması, `prompt_patterns.md`'deki boş bölüm.

## Açık Sorular / Blockers
- **"Ses Ver" üyelik tasarımı** — henüz hiçbir seçenek karara bağlanmadı,
  yeni sohbette konuşulacak (bkz. Sırada #0).
- **Telegram grubundan şarkı isteği alınsın mı?** Karara bağlanmadı.
- **Reddet'te her yüklemede yeniden sorma** kullanıcı kararı; KVKK/GDPR açısından
  "rızayı yıpratma" riski taşıdığı belirtildi (kullanıcı yine de istedi). Şikâyet
  gelirse ilk gözden geçirilecek yer.
- **Sunucuda eski Claude oturumları** RAM tutuyor — kullanıcı şimdilik kapatmak istemedi.
- Repo dışı kurulum (`qr-menu-queue.service`, `qr-menu-telegram.service`,
  `.env`'deki `GEMINI_*`/`TELEGRAM_*`) git'te değil, sunucu yeniden kurulursa elle
  oluşturulmalı.
- **Ortak test DB:** `php artisan test` `qr_menu_test`'i her çalışmada sıfırlar
  (RefreshDatabase). Aynı DB'ye bağlı bir önizleme/elle test varsa verisi silinir.
