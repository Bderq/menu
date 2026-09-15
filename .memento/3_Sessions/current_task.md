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

## Sırada / Next
1. **Commit #7**: `feat(analytics): yoğunluk, masa QR aktivitesi, sadakat,
   mesaj widget'ları` (§2.1, §2.4, §2.5 — Analitik sayfasına;
   `GoogleReviewFunnel` yeniden yazımı da burada).
2. Commit #8: ana panelden analitik widget'larını kaldırma.
3. Commit #9: 2-3 gün gözlem + §8 tam sıfırlama (TRUNCATE CASCADE,
   guest_messages+song_requests korunur). Not: `interactions.visit_id`
   foreign key'i restore sırasında tam eklenemedi (bkz. decisions.md) —
   bu sıfırlamayı engellemez, TRUNCATE zaten hepsini temizleyecek.
4. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması
   (login gerektiği için Claude yapamıyor, kullanıcı kontrol etmeli).
5. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir — ayrı
   karar, insights planı kapsamı dışında.
6. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de
   doğrulandı).
7. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
8. Devreden eski sorular: iş günü sınırı, kampanya çakışma kuralı,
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
