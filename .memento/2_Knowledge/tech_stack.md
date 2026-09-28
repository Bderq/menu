# Tech Stack Detail

<!-- AUTO-DETECTED, verify -->

- **Backend:** Laravel 12.x, PHP ^8.2
- **Admin panel:** Filament v5.1 (`app/Filament/Resources`, `Pages`, `Widgets`)
- **Frontend:** React 19.x + Inertia.js v2 (`resources/js/Pages`, `resources/js/Components`)
- **Styling:** Tailwind CSS v4 — CSS-based config (no `tailwind.config.js`), tokens live in [resources/css/app.css](../../resources/css/app.css) via `@theme`
- **Animations:** Framer Motion v12
- **Build:** Vite v7 + laravel-vite-plugin
- **Other libs:** ag-grid-community (data grids), lucide-react (icons), tightenco/ziggy (route helpers in JS), intervention/image, solution-forest/filament-tree
- **Testing:** PHPUnit 11 (`tests/Feature`, `tests/Unit`), no JS test runner configured.
  `tests/TestCase.php` global olarak `Http::preventStrayRequests()` uyguluyor
  (2026-09-15 gecesi eklendi — bir test gerçek Telegram grubuna sahte mesaj
  attı, bkz. decisions.md). `phpunit.xml` yalnızca `DB_DATABASE` ve
  `QUEUE_CONNECTION=sync`'i override ediyor — `TELEGRAM_BOT_TOKEN`,
  `GEMINI_API_KEY`, Spotify anahtarları gerçek `.env`'den geliyor. Bir job
  dispatch eden/dış API çağıran akışı test ederken **mutlaka**
  `Queue::fake()` veya ilgili `Http::fake()` kullan.
- **⚠️ Tek ortam:** ayrı bir dev/staging veritabanı YOK. `.env`'deki
  `DB_DATABASE=qr_menu_db` PRODUCTION'dır. `qr_menu_test` yalnızca
  `phpunit.xml`'in `DB_DATABASE` override'ıyla test koşularken devreye girer.
  Herhangi bir `php artisan tinker`/`psql`/migration komutu bu önek
  olmadan çalıştırılırsa **doğrudan production'a gider** — 2026-09-15
  gecesi bu yüzden production DB'si yanlışlıkla bozuldu (bkz.
  `3_Sessions/decisions.md` "🔴 Incident"). Kural: prod DB'ye dokunan/
  debug amaçlı herhangi bir komuttan önce bağlı olunan veritabanı
  açıkça teyit edilir.
- **Dev workflow:** `composer run dev` runs `php artisan serve` + queue listener + `artisan pail` (logs) + `npm run dev` concurrently
- **⚠️ Ayrı deploy adımı yok:** `/var/www/qr-menu` doğrudan canlıda serve
  ediliyor (nginx+php-fpm bu dizine bakıyor). Bir PHP/JS dosyasını
  değiştirip commit atmak (veya `npm run build` çalıştırmak) **anında
  canlıya çıkar** — ayrı bir "deploy" adımı, rsync, container rebuild yok.
  Yalnızca **veritabanı migration'ları** manuel kalıyor (`php artisan
  migrate --force`) — kod ile şema arasında senkron bozulursa (migration
  koşulmadan yeni kolon kullanan kod commit'lenirse) canlıda anında hata
  üretir. 2026-09-15 gecesi bu yüzden "Ses Ver" formu hata verdi: kod
  (guest_messages.visit_id/table_id yazıyordu) zaten canlıydı ama migration
  bir DB restore sonrası geride kalmıştı. Kural: kod + migration'ı içeren
  bir commit sonrası migration'ı unutmadan hemen `migrate --force` çalıştır.

Domain: multi-branch (multi-store) digital QR menu system with a campaign engine (fixed price / percentage / bundle / X-get-Y discounts) and time-based scheduling including overnight windows.

## External services (2026-09-15)

- **Spotify Web API** — per-store credentials in the `stores` table
  (`spotify_client_id` / `spotify_client_secret` / `spotify_refresh_token`;
  last two are `encrypted` casts). Each store has its **own Spotify
  developer app**, so redirect URIs and scopes are configured per app.
  Tokens must carry `user-modify-playback-state` for queueing, plus the
  two read scopes for "now playing". Used by `app/Services/SpotifyService.php`.
- **Google Gemini** — song-request detection, REST `generateContent` with
  a JSON response schema (no SDK). `GEMINI_API_KEY` / `GEMINI_MODEL`.
- **Telegram Bot API** — guest-message notifications and the inline
  buttons that queue a track. `TELEGRAM_BOT_TOKEN` / `TELEGRAM_CHAT_ID`
  (currently a group) / `TELEGRAM_WEBHOOK_SECRET`.

## Server-side runtime (not in git)

Queue driver is `database`. Two systemd units were created on the host
and are **not** part of the repo — a fresh server needs them recreated:

- `qr-menu-queue.service` → `php artisan queue:work` (the project had no
  queue worker at all before 2026-09-15)
- `qr-menu-telegram.service` → `php artisan telegram:poll` (long-polling
  for button presses; the webhook path exists but Telegram could not
  reliably reach this server)

Related but separate: `/var/www/spotify-agent` (music.crashtheroof.com) is
an independent Laravel app that schedules Spotify playback per location.
qr-menu does **not** call it — see decisions.md 2026-09-15.

## Laravel cache'leri canlıda AÇIK (2026-09-21)

`APP_ENV=production`; `bootstrap/cache/{config,routes-v7,events}.php` mevcut.
- **Yeni route/config ekleyince** canlıda `php artisan route:cache` / `config:cache`
  yenile, yoksa yeni route 404 verir (bkz. `/gizlilik` olayı, decisions.md 2026-09-21).
- **Testi cache'i silmeden koş** — config cache prod DB'yi gösterir, `TestCase` koruması
  reddeder: `APP_CONFIG_CACHE=/nonexistent/c.php APP_ROUTES_CACHE=/nonexistent/r.php
  APP_EVENTS_CACHE=/nonexistent/e.php php artisan test`. (`config:clear` yapılırsa
  `config:cache` ile geri kurmayı unutma.)
- `qr_consent` çerezi `encryptCookies(except:)` listesinde (JS düz yazar); testte
  `withUnencryptedCookie` kullan.
- Canlı `visits.visitor_id` üzerinde FK **yok** (restore sonrası), test DB'de var —
  şema varsayan migration'lar canlı şemayı (`pg_constraint`) kontrol etmeli.

## Frontend doğrulama notları (2026-09-19)

- `public/build` **git'te değil** (`.gitignore`); `npm run build` çalıştırınca canlı
  site hemen yeni JS'i alır. Frontend değişikliği = build + (varsa) migration.
- JS test runner yok. UI'ı canlı DB'ye dokunmadan doğrulamak için izole önizleme
  yöntemi ve tuzakları `decisions.md` → "2026-09-19 Tooling notu" (CDP + gerçek mobil
  UA; `--virtual-time-budget` framer-motion'ı yanıltır; `php artisan test`
  `qr_menu_test`'i sıfırlar; port 8123 başka bir uygulamaya ait).
- Poster bileşenleri: `resources/js/Components/Posters/` (`PosterHost` seçim/gösterim
  kuralı/analitik, renderer'lar `WelcomePopup|StoryPoster|SnapshotStack|PhotoPoster`,
  ortak yardımcılar `shared.js`). Mağaza rengi `--store` CSS değişkeni.
