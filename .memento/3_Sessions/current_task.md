# Current Task

## Şu An / Now

**Poster sistemi genişletmesi TAMAMLANDI ve canlıda** (`docs/PLAN-poster-types.md`,
commit'ler `3eb1fde` … `e5b3752`). Poster artık "slayt seti"; 4 gösterim tipi,
poster başına sıklık ve haftalık takvim, analitik + huni widget'ı var. Detay
`decisions.md`'de (2026-09-19 kayıtları) ve `business_logic.md` → "Poster sistemi".

- **Tipler:** `welcome` (mevcut popup), `story` (tam ekran, otomatik), `snapshot`
  (şipşak fotoğraf yığını), `photo` (yalnızca fotoğraf). Story/şipşak/fotoğraf
  1–6 slayt, karşılama tam 1. Fotoğraf yalnızca `photo` tipinde zorunlu.
- **Sıklık:** varsayılan her girişte; saatte/günde/haftada/ayda 1 seçilebilir.
- **Takvim:** gün(ler) + tek saat aralığı (Europe/Istanbul; gece yarısı geçen
  aralık başladığı güne ait).
- **Analitik:** `poster_view/slide/close` olayları + Davranış sayfasında
  "Poster Hunisi" (`PosterFunnelTable`).
- **Canlı DB migration'ları (hepsi `Ran`):** `type`, `poster_slides`, veri taşıma,
  eski sütunları düşürme, `frequency`, `schedule_*`. Her adımdan önce
  `storage/backups/qr_menu_db_pre_*` dump'ı alındı.
- Tasarım artifact'ı: "Poster Laboratuvarı" (claude.ai artifact
  `WQGdJzkoW14fkgbvifvyaW`, 6 tip taslağı; F/B seçildi, kalan taslaklar
  uygulanmadı: Ticker, Flyer Duvarı, VHS Glitch, Sticker Banner).

### ⚠️ Kullanıcının commitlenmemiş, devam eden işleri (Claude'un DEĞİL)
Oturum sonunda çalışma ağacında duruyor; **Claude commit etmedi/dokunmadı:**
- **Şube bazlı poster** (`poster_store` pivot; boş = tüm şubeler): `app/Models/Poster.php`,
  `PosterResource.php` (değişiklikli), `database/migrations/2026_09_20_100000_create_poster_store_table.php`
  (**canlıda zaten `Ran`**), `tests/Feature/PosterStoreScopeTest.php`. Bu, plandaki
  §7-3 açık sorusunun cevabı gibi duruyor — kod commitlenince plan/decisions güncellenmeli.
- **Tütün uyarısı şeridi:** `TobaccoNoticeBar.jsx`, `stores` migration'ı (`Ran`),
  `MenuController.php`, `Menu/Index.jsx`, `StoreForm.php`, `resources/css/app.css`.
- Ayrıca `CampaignResource.php` / `ProductForm.php` (ImageOptimizer'a geçiş),
  `BehaviorDashboard.php` + `DrawerOpenStat.php` (yeni widget).
- Bu değişiklikler yüzünden tam pakette **`ProductCreateTest` başarısız**
  (`data.category_id` doğrulaması) — poster koduyla ilgisiz, `ProductForm.php`
  değişikliğinden geliyor olabilir; commit'ten önce düzeltilmeli.

### Önceki iş: `docs/PLAN-analytics-insights.md`
**Commit #1-8 tamamlandı ve canlıda** (§9 sırası): `interactions.meta`/`trackEvent`,
`product_view`/`filter`/`drawer_open`/`tab`, `campaign_impression` + huni,
Google review hunisi kök neden fix'i, `guest_messages.visit_id/table_id`,
`BehaviorDashboard` + widget'lar, ana panelden analitik widget'larının
kaldırılması. Ek olarak test sızıntısı (`81ba3a1`) ve masa re-scan bug'ı
(`e68f4f8`) düzeltildi. Bu projede ayrı deploy adımı yok: `/var/www/qr-menu`
doğrudan serve ediliyor, her commit anında canlıda (frontend için `npm run build`
gerekir, `public/build` git'te değil; DB migration'ları ayrı manuel adım).

**Kalıcı kural (tech_stack.md'de):** ayrı dev/prod DB yok — `qr_menu_db` =
production. `tinker`/`psql`/migration öncesi bağlı DB açıkça teyit edilir,
migration öncesi yedek alınır. (2026-09-15'te bu kuralın ihlali production'ı
bozmuştu, bkz. decisions.md.)

## Sırada / Next
1. **Gerçek poster oluşturup telefondan bakmak** — canlıdaki tek poster ("Test",
   `photo` tipi) şu an pasif. Story/şipşak/fotoğraf, sıklık ve takvim gerçek
   cihazda (dokunma, kaydırma hissi) henüz denenmedi; takvim ve tek slaytlı
   story/şipşak tarayıcıda görsel test edilmedi (yalnızca mantık/admin testleri).
2. Kullanıcının bekleyen işlerini (şube bazlı poster, tütün uyarısı) commitlemesi;
   `ProductCreateTest` düzeltmesi. Şube bazlı poster gelince: `PosterFunnelTable`
   şube filtresi ile uyumu ve plan §7-3 güncellemesi.
3. **Olası genişlemeler (istenirse):** günlere göre farklı saat aralığı (şimdi tek
   aralık; iki ayrı poster ile çözülür), fotoğraf tipinde link/CTA, Story'de
   arkada menünün görünmesi.
4. **Analytics insights Commit #9** (§9, son adım) — 2-3 gün gözlem + §8 tam
   sıfırlama (TRUNCATE CASCADE, `guest_messages`+`song_requests` korunur).
   **Otomatik/loop içinde çalıştırılmayacak** — kullanıcı kendisi "sıfırla" demeli.
   (Not: poster olayları `interactions`'ta; sıfırlama onları da siler.)
5. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması
   (login gerektiği için Claude yapamıyor; Poster Hunisi de orada).
6. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir — ayrı karar.
7. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de doğrulandı).
8. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
9. Devreden eski sorular: kampanya çakışma kuralı, `CampaignType::COLLECTIVE`'in
   README'de eksik olması, `prompt_patterns.md`'deki boş bölüm.

## Açık Sorular / Blockers
- **Telegram grubundan şarkı isteği alınsın mı?** Karara bağlanmadı.
- **Sunucuda eski Claude oturumları** RAM tutuyor — kullanıcı şimdilik kapatmak istemedi.
- Repo dışı kurulum (`qr-menu-queue.service`, `qr-menu-telegram.service`,
  `.env`'deki `GEMINI_*`/`TELEGRAM_*`) git'te değil, sunucu yeniden kurulursa elle
  oluşturulmalı.
- **Ortak test DB:** `php artisan test` `qr_menu_test`'i her çalışmada sıfırlar
  (RefreshDatabase). Aynı DB'ye bağlı bir önizleme/elle test varsa verisi silinir.
