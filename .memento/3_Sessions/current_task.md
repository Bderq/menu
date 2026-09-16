# Current Task

## Şu An / Now

**`docs/PLAN-analytics-insights.md`** uygulanıyor, §9 commit sırasına göre.
Tüm §10 kararları ve §7 şüpheleri netleşti/doğrulandı (`decisions.md`'de
detaylı). **Commit #1-8 tamamlandı, commitlendi ve canlıda çalışıyor** — bu
projede ayrı bir deploy adımı yok, `/var/www/qr-menu` doğrudan serve
ediliyor, her commit anında canlıya çıkıyor (yalnızca DB migration'ları
ayrı manuel adım, hepsi uygulandı).

- **#1** (`54300bb`): `interactions.meta`, genel `trackEvent`, "En Çok
  Satanlar" heartbeat bug fix'i.
- **#2** (`f73c7be`): `product_view`, `filter`, `drawer_open`, `tab` olayları.
- **#3** (`c814947`): `campaign_impression` + `CampaignFunnelTable`.
- **#4** (`1bf36e3`): Google review hunisi kök neden fix'i (§3).
- **#5** (`1ed50e8`): `guest_messages.visit_id/table_id`, Telegram'a masa
  bilgisi, `visits.ended_at` throttle'lı güncelleme.
- **#6**: `BehaviorDashboard` sayfası + 7 yeni widget.
- **#7**: Analitik sayfasına 7 widget daha + `GoogleReviewFunnel` (kişi
  bazlı, aralık+şube filtreli) yeniden yazımı.
- **#8** (`bd1ebd9`): ana `/admin` panelinden analitik widget'ları kaldırıldı
  (`discoverWidgets()` → açık `->widgets([])` listesi).

Tüm migration'lar canlıda `Ran`, `config:cache`+`optimize` tazel, "Ses Ver"
formu ve masa akışı kullanıcı tarafından canlıda test edildi.

**Bu oturumun sonunda ek olarak iki şey daha bulunup düzeltildi:**
- **Test sızıntısı** (`81ba3a1`): `GuestMessageTableLinkTest`,
  `QUEUE_CONNECTION=sync` (test env) + gerçek `TELEGRAM_BOT_TOKEN`/
  `GEMINI_API_KEY` (override edilmiyor) kombinasyonuyla test paketi
  çalıştıkça **gerçek Telegram grubuna** sahte "Spotify bağlı değil"
  mesajları gönderiyordu. `Queue::fake()` + `TestCase`'e global
  `Http::preventStrayRequests()` ile kalıcı olarak kapatıldı.
- **Masa re-scan bug'ı** (`e68f4f8`): bir oturumda ilk okutulan masa kalıcı
  kalıyordu — aynı kişi 30 dk içinde farklı bir masa okutsa bile eski masa
  raporlanıyordu. `TrackVisitor.php` artık her yeni `?masa=` taşıyan sayfa
  yüklemesinde oturumun masasını güncelliyor.

## 🔴→✅ Bu oturumda yaşanan kritik olay (ÇÖZÜLDÜ)
Claude bir widget bug'ını debug ederken `tinker`'ı `DB_DATABASE=qr_menu_test`
önekini unutarak çalıştırdı → production (`qr_menu_db`) yanlışlıkla
bozuldu, site 404 verdi. Yedekten (`storage/backups/
qr_menu_db_full_20260915_182821.dump`) kullanıcı kendi terminalinden
kurtardı; ardından migration/cache senkron sorunları giderildi. Kullanıcı
siteyi ve "Ses Ver" formunu test etti, çalıştı — tam detay `decisions.md`'de.

**Kalıcı kural (tech_stack.md'ye işlendi):** Bu sunucuda ayrı dev/prod DB
yok — `qr_menu_db` = production. Herhangi bir `tinker`/`psql`/migration
komutundan önce bağlı DB açıkça teyit edilecek. Testler de artık
`Http::preventStrayRequests()` ile dış servislere sızamıyor.

## Sırada / Next
1. **Commit #9** (§9, son adım) — 2-3 gün gözlem + §8 tam sıfırlama
   (TRUNCATE CASCADE, `guest_messages`+`song_requests` korunur). **Otomatik/
   loop içinde çalıştırılmayacak** — kalıcı veri silme işlemi, kullanıcı
   gözlem süresi geçtikten sonra kendisi "sıfırla" demeli.
2. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması
   (login gerektiği için Claude yapamıyor).
3. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir — ayrı
   karar, insights planı kapsamı dışında.
4. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de
   doğrulandı).
5. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
6. Devreden eski sorular: iş günü sınırı, kampanya çakışma kuralı,
   `CampaignType::COLLECTIVE`'in README'de eksik olması,
   `prompt_patterns.md`'deki boş bölüm.

## Açık Sorular / Blockers
- **Telegram grubundan şarkı isteği alınsın mı?** Karara bağlanmadı.
- **Sunucuda eski Claude oturumları** RAM tutuyor — kullanıcı şimdilik
  kapatmak istemedi.
- Repo dışı kurulum (`qr-menu-queue.service`, `qr-menu-telegram.service`,
  `.env`'deki `GEMINI_*`/`TELEGRAM_*`) git'te değil, sunucu yeniden kurulursa
  elle oluşturulmalı.
