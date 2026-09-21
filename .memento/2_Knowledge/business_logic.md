# Business Logic

<!-- AUTO-DETECTED, verify -->

## Campaign scheduling supports overnight windows
> [app/Services/CampaignService.php:91-113](../../app/Services/CampaignService.php#L91-L113) — a campaign schedule's `start_time`/`end_time`
> can wrap past midnight (e.g. 22:00–04:00). The code branches on whether
> `start_time <= end_time` (same-day window) vs. `start_time > end_time`
> (overnight window, checked against both "yesterday" and "today" day-of-week
> entries). The same logic is re-implemented as a query builder chain in
> `getActiveCampaigns()` further down the same file. Any new time-window
> logic touching campaigns must replicate this same-day/overnight branching,
> not assume a simple range check.

## Percentage-discount math is duplicated across ~4 call sites, not shared
> `discount = (originalPrice * campaign.value) / 100; newPrice = originalPrice - discount`
> is reimplemented independently in:
> [CampaignService.php:218-219](../../app/Services/CampaignService.php#L218-L219),
> [CampaignService.php:249-250](../../app/Services/CampaignService.php#L249-L250),
> [MenuService.php:264-265](../../app/Services/MenuService.php#L264-L265), and
> [MenuService.php:293-294](../../app/Services/MenuService.php#L293-L294) (this last one inlined as
> `optPrice - ((optPrice * campaign.value) / 100)`, same formula, different
> expression shape). If the discount formula ever changes, all four sites
> need updating — there's no shared helper today.

## Campaign types (from `app/Enums/CampaignType.php`)
> Five types exist in code: `FIXED_PRICE`, `PERCENTAGE`, `BUNDLE`, `X_GET_Y`,
> and `COLLECTIVE`. The README's feature list only mentions four (Fixed
> Price, Percentage, Bundle, X-Get-Y) — `COLLECTIVE` (tiered/group pricing,
> see the `collective_tiers`/`tiers[0]['price']` handling next to each
> PERCENTAGE branch above) is implemented but undocumented in the README.
> Confirm with the user whether that's intentional (unfinished/internal
> feature) before treating the README's list as authoritative.

## "Ses Verin" guest messages can be song requests (2026-09-15)
> Every guest message goes through `ProcessGuestMessage` (queued). Gemini
> classifies it: if it is **not** a song request — or the store has no
> Spotify credentials — a plain notification goes to Telegram and nothing
> else happens. If it **is** a song request, the extracted artist/title is
> searched on **that store's own** Spotify account and a `song_requests`
> row is created with the top 3 candidates.
>
> A request is only queued when a human presses the Telegram button —
> nothing is ever added to playback automatically. Status flow:
> `pending → processing → queued | dismissed` (plus `not_found` when
> Spotify returns no match). `processing` is a lock, not a resting state:
> a failed attempt returns the row to `pending` so the buttons stay live.
>
> Requests arrive **only from the menu's "Ses Verin" form**. Messages
> typed into the Telegram group itself are not read by the system.
>
> Guest messages are rate-limited to **2 per day per visitor per store**,
> keyed by the `qr_menu_visitor_id` cookie (falls back to IP when the
> cookie is missing), plus a **20/hour per IP** ceiling against abuse.
> The limiter lives in `AppServiceProvider::boot()`, not `routes/web.php`
> — see decisions.md 2026-09-15. Keying by IP alone was wrong: everyone
> on a venue's wifi shares one public IP and therefore one quota.

## Poster sistemi (2026-09-19)
> Menü açılışında gösterilen tanıtım posteri. **Poster = slayt seti**
> (`posters` + `poster_slides`). `Poster::getActive()` aynı anda **tek** set
> döner: `is_active`, tarih aralığı, haftalık takvim ve slayt varlığı süzüldükten
> sonra **en yüksek `priority`**. Slaytsız set gösterilmez.
>
> **Tipler** (`posters.type`): `welcome` (tam 1 slayt), `story` (otomatik ilerler),
> `snapshot` (şipşak fotoğraf yığını), `photo` (yalnızca fotoğraf, metinsiz). Diğer
> üçü 1–6 slayt. **Fotoğraf yalnızca `photo` tipinde zorunlu**; diğerlerinde yoksa
> `store.theme_color` tonlu desen gösterilir. Vurgu rengi mağazanın `theme_color`'ı.
>
> **Sıklık** (`frequency`, varsayılan `always`): her girişte, ya da saatte/günde/
> haftada/ayda 1 — posterin o **cihazda** en son gösterilmesinden itibaren kayan
> pencere (tarayıcı `localStorage`; gizli sekme/başka cihaz yeniden gösterir).
> Poster veya slaytı düzenlenince (`updated_at`) pencere beklenmeden yeniden gösterilir.
>
> **Haftalık takvim** (`schedule_days` + `schedule_from/to`, Europe/Istanbul):
> boş gün = her gün, boş saat = gün boyu; bitiş < başlangıç ise gece yarısını
> geçer ve **başladığı güne aittir**. Tarih aralığıyla (`starts_at/ends_at`) birlikte
> uygulanır. Sayfa yüklenirken değerlendirilir. Günlere göre farklı saat yok.
>
> **Analitik:** `poster_view` / `poster_slide` / `poster_close` (`via`: `x|end|cta`)
> olayları `interactions`'a yazılır; Davranış sayfasında "Poster Hunisi" slayt slayt
> ulaşmayı ve kapanış nedenlerini gösterir. Poster açıkken anket ve Google review
> popup'ları bekler.
>
> **Şube kapsamı:** `posters` global'di; kullanıcı şube bazlı poster (`poster_store`,
> boş = tüm şubeler) üzerinde çalışıyor — commitlenmedi, bkz. current_task.md.

## Open questions (couldn't resolve from code)
- ~~business day boundary~~ → **Resolved 2026-09-15:** a "business day" starts
  at **06:00** local time. `MenuController` counts distinct visit days as
  `DATE(started_at - INTERVAL '6 hours')` to decide whether the Google review
  popup may show (2nd distinct business day). Analytics reports will use the
  same 06:00 shift for day/hour buckets (PLAN-analytics-insights §0).
- <TODO: any pricing rules around combining multiple active campaigns on
  the same product — first-match, stacking, or highest-discount-wins?>
