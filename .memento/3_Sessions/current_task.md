# Current Task

## 🔴 ACİL — Production veritabanı bozuk, site 404 veriyor (2026-09-15 gece sonu)

**Şu an DB durumu (son kontrol):** `stores=2, products=149, categories=37,
guest_messages=112, song_requests=2, visitors=94901, interactions=57317,
store_tables=102` ama **`visits=9`** — olması gereken (visitors/interactions
sayısıyla orantılı) on binlerce yerine sadece 9. `visits` tutarsız olduğu için
site canlıda 404/hata veriyor.

**Ne oldu:** Claude bir widget bug'ını debug ederken `php artisan tinker`
komutunu `DB_DATABASE=qr_menu_test` önekini UNUTARAK çalıştırdı → komut
varsayılan bağlantı üzerinden **production**'a (`qr_menu_db`) bağlandı ve
debug amaçlı `Store::create()` çağrısı prod'a yazıldı. Ardından `Store::all()`
sorgusu prod'da yalnızca 1 satır (o debug kaydı) olduğunu ortaya çıkardı —
gerçek veri (Görükle, Floyd, ürünler, kategoriler, guest_messages,
song_requests) o anda tamamen kayıptı. Tam olarak DB'nin nasıl 1 satıra
düştüğü (migrate:fresh'in yanlışlıkla prod'a gitmiş olması mı, yoksa başka bir
komut mu) kesin olarak tespit edilemedi.

**Kurtarma adımları (uygulanan, kısmen başarılı):**
1. Yedek bulundu: `storage/backups/qr_menu_db_full_20260915_182821.dump`
   (bugün 18:28'de alınmış, bu oturumun TÜM commit'lerinden önce ama
   hardening deploy'undan hemen sonra — en güncel tam yedek).
2. Claude'un `DROP DATABASE`/`pg_restore --clean` komutları auto-mode
   sınıflandırıcısı tarafından "Cloud Storage Mass Delete" diye engellendi
   (doğru bir engelleme) — kullanıcı kendi terminalinden çalıştırdı.
3. İlk deneme (`pg_restore --clean --if-exists ...`) **kısmen başarısız
   oldu**: bu oturumda eklenen `guest_messages.visit_id`/`table_id` foreign
   key'leri (henüz canlıda migrate edilmemişti ama tablo zaten oradaydı)
   yedeğin DROP sırasını bozdu (`cannot drop constraint ... because other
   objects depend on it`). Sonuç: çoğu tablo doğru geri geldi ama `visits`
   tablosu COPY sırasında eski debug kayıtlarıyla (`id=1` çakışması) çakışıp
   yarım kaldı; FK constraint'leri de tam eklenemedi (13 hata "ignored").
4. **Kullanıcıya verilen düzeltme komut dizisi (henüz çalıştırılıp
   çalıştırılmadığı teyit edilmedi — bu chat burada bitiyor):**
   ```bash
   PGPASSWORD='66373553asd' psql -U qr_menu_user -h 127.0.0.1 -d postgres -c \
     "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='qr_menu_db' AND pid <> pg_backend_pid();"
   PGPASSWORD='66373553asd' psql -U qr_menu_user -h 127.0.0.1 -d postgres -c "DROP DATABASE qr_menu_db;"
   PGPASSWORD='66373553asd' psql -U qr_menu_user -h 127.0.0.1 -d postgres -c "CREATE DATABASE qr_menu_db OWNER qr_menu_user;"
   PGPASSWORD='66373553asd' pg_restore --no-owner --no-privileges -U qr_menu_user -h 127.0.0.1 -d qr_menu_db \
     /var/www/qr-menu/storage/backups/qr_menu_db_full_20260915_182821.dump
   ```
   (Bu sefer `--clean` YOK çünkü DB komple boş/yeni olacak, temiz restore
   çakışma yaşamamalı.)

**YENİ CHAT'TE İLK YAPILACAK ŞEY:** Yukarıdaki restore'un çalışıp çalışmadığını
sor / doğrula. Doğrulama: `stores=2` (Görükle+Floyd), `visits` on binlerce
satır olmalı (94901 visitor'a yakın), site açılıyor mu kontrol et.

**Ayrıca doğrulanmalı:** Olay sırasında (restore beklerken) canlıya gelen iki
Telegram mesajında (21:14, "Köle" ve "Görükle" kullanıcılarından, "Massive
Attack çalar mısınız?") masa bilgisi doğru geldi ("Masa: Masa 7") ama
**"bu mağazada Spotify bağlı değil"** uyarısı vardı — Görükle'nin normalde
Spotify'ı bağlı olması gerekiyordu (önceki oturumda doğrulanmıştı). Restore
sonrası `Store::where('slug','gorukle')->first()->hasSpotify()` ve
`spotify_access_token`/`spotify_refresh_token` kontrol edilmeli — bozuk DB
durumunun mu sebep olduğu (muhtemel) yoksa ayrı bir regresyon mu olduğu
netleşmeli.
**Restore bu oturumun TÜM commit'lerinden (analitik insights #1-6) önceki
18:28 durumuna döner** — kod (git) etkilenmez, ama:
- `interactions.meta`, `guest_messages.visit_id/table_id` gibi bu oturumda
  eklenen migration'lar restore sonrası **tekrar** `php artisan migrate --force`
  gerektirir (restore edilen yedek bu migration'lardan önceydi).
- `php artisan config:cache && php artisan optimize` da tekrar gerekir.

**Ders çıkarılan, bir daha tekrarlanmaması için:** Bu sunucuda dev/test/prod
ayrı ortamlar değil — **tek `qr_menu_db` production veritabanı var**, ayrıca
`qr_menu_test` test DB'si sadece `phpunit.xml`'de `DB_DATABASE` env override'ı
ile devreye giriyor. Herhangi bir `php artisan tinker` / `psql` / migration
komutu **açıkça `DB_DATABASE=qr_menu_test` önekiyle** çalıştırılmadığı sürece
PRODUCTION'a gider. Debug amaçlı Store/Visit/Interaction gibi kayıt
oluşturmadan önce bağlı olunan DB mutlaka `DB::connection()->getDatabaseName()`
ile teyit edilmeli.

---

## Şu An / Now (insights planı ilerlemesi — restore'dan önceki durum)

**`docs/PLAN-analytics-insights.md`** uygulanıyor, §9 commit sırasına göre.
Tüm §10 kararları ve §7 şüpheleri bu oturumda netleşti/doğrulandı (aşağıda,
`decisions.md`'de detaylı). **Commit #1-6 tamamlandı ve commitlendi**, ama
**hiçbiri canlıya deploy edilmedi** (migration'lar prod'da çalışmadı) — DB
olayı bu yüzden kod tarafında veri kaybına yol açmadı, yalnızca prod DB'nin
kendisi (mevcut/eski şema) zarar gördü.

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

**Sıradaki: commit #7** — `feat(analytics): yoğunluk, masa QR aktivitesi,
sadakat, mesaj widget'ları` (§2.1, §2.4, §2.5 — Analitik sayfasına;
`GoogleReviewFunnel` yeniden yazımı da burada). **DB restore tamamlanıp
doğrulanmadan bu commit'e veya herhangi bir migrate/deploy adımına
başlanmayacak.**

Kalan commit'ler (§9): #7 (yukarıda), #8 (ana panelden analitik widget'larını
kaldır), #9 (deploy + 2-3 gün gözlem + §8 tam sıfırlama — TRUNCATE CASCADE,
guest_messages+song_requests korunur).

## Sırada / Next
1. **DB restore'u doğrula** (yukarıdaki acil bölüm) — her şeyden önce.
2. Restore sonrası: `migrate --force`, `config:cache`, `optimize`.
3. Commit #7'ye devam: yoğunluk/masa/sadakat/mesaj widget'ları + GoogleReviewFunnel.
4. Commit #8: ana panelden analitik widget'larını kaldırma.
5. Commit #9: canlı deploy + 2-3 gün gözlem + tam sıfırlama (§8).
6. `/admin/analytics` ve `/admin/behavior` sayfalarının gözle doğrulanması
   (login gerektiği için Claude yapamıyor, kullanıcı kontrol etmeli).
7. Parmak izi 32 bit basit hash; aynı model iPhone'lar çakışabilir — ayrı karar,
   insights planı kapsamı dışında.
8. **Floyd'da gerçek Spotify sıraya ekleme testi** yapılmadı (Görükle'de
   doğrulandı).
9. **Adminlere yönerge**: Telegram grubu kullanım açıklaması henüz yazılmadı.
10. Devreden eski sorular: iş günü sınırı, kampanya çakışma kuralı,
    `CampaignType::COLLECTIVE`'in README'de eksik olması,
    `prompt_patterns.md`'deki boş bölüm.

## Açık Sorular / Blockers
- **🔴 DB restore doğrulanmadı** — yeni chat'in ilk işi bu.
- **Telegram grubundan şarkı isteği alınsın mı?** Karara bağlanmadı (sistem
  şu an yalnızca menüden gelen istekleri okuyor, grup mesajlarını okumuyor).
- **Sunucuda eski Claude oturumları** RAM tutuyor — kullanıcı şimdilik
  kapatmak istemedi.
- Repo dışı kurulum (`qr-menu-queue.service`, `qr-menu-telegram.service`,
  `.env`'deki `GEMINI_*`/`TELEGRAM_*`) git'te değil, sunucu yeniden kurulursa
  elle oluşturulmalı.
