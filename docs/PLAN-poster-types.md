# PLAN: Poster Tipleri — Story (B) ve Şipşak Yığın (F)

> **Type:** WEB (Laravel 12 + React/Inertia + Filament v5)
> **Amaç:** Tek tip (tam ekran karşılama popup'ı) olan poster sistemine iki yeni gösterim tipi
> eklemek ve admin panelden tip seçilebilir hale getirmek.
> **Durum (2026-09-19):** Commit #1–#7 + Poster Hunisi widget'ı tamamlandı ve canlıda. Eski sütunlar düşürüldü.
> **Tasarım referansı:** Claude artifact "Poster Laboratuvarı" — Tip B (Zine Story) ve Tip F (Şipşak Yığın).

---

## 0. İlkeler

- **Poster = slaytlar içeren bir set.** Zamanlama (`starts_at`/`ends_at`), `priority`, `is_active`
  set (poster) seviyesinde kalır; içerik slayt seviyesine iner.
- **Fotoğraf hiçbir tipte zorunlu değil.** Görselsiz slayt her tipte düzgün render olmalı (§4).
- **Tek aktif set:** `Poster::getActive()` yine tek bir set döner (en yüksek öncelik). Davranış değişmez.
- **Marka dili:** sert köşe, offset gölge, blur yok; vurgu rengi mağazanın `theme_color` değeri
  (sabit mavi/lacivert yok).
- Mevcut posterler kayıpsız migrate edilir: her biri tek slaytlı `welcome` olur.

---

## 1. Tipler

| type | Slayt sayısı | Görünüm | Kapatma |
|---|---|---|---|
| `welcome` | 1 (sabit) | Mevcut tam ekran popup (`WelcomePoster.jsx`) | ✕ + backdrop tıklaması |
| `story` | 1–6 | Tam ekran, üstte kalın ilerleme çubukları, otomatik ilerler (3.4 sn), sağ/sol dokunuşla gezinme, geçiş ani kesme | Sağ üst ✕, son slaytta otomatik |
| `snapshot` | 1–6 | Şipşak fotoğraf yığını: bantlı, hafif eğik, altta el yazısı `caption` + başlık/açıklama/buton; dokununca sağa fırlar; üstte nokta göstergesi (sayı yazmaz) | Fotoğrafın siyah karesinin sağ üst köşesinde ✕ |
| `photo` | 1–6 | Yalnızca fotoğraf, metin/buton yok: sert kenarlıklı çerçeve, arkada loş menü, dokununca sıradaki, sağ üstte ✕. Fotoğraf **zorunlu** (tek tip). | Sağ üst ✕, backdrop, son fotoğrafta otomatik |

Fotoğrafsız görünüm:
- `story`: arka plan `theme_color` tonlu desen (artifact'taki `s1..s3` gradient mantığı).
- `snapshot`: siyah kare yerine `theme_color` tonlu desenli placeholder (kare yine durur, çerçeve bozulmaz).

---

## 2. Veri Modeli

**Migration 1** — `posters`:
- `type` string, default `welcome` (enum: `welcome|story|snapshot`).

**Migration 2** — yeni `poster_slides`:

| sütun | tip | not |
|---|---|---|
| `id` | bigint | |
| `poster_id` | FK → posters, cascadeOnDelete | index |
| `sort` | unsignedSmallInteger | 0'dan |
| `title` | string(80) | zorunlu |
| `badge_text` | string nullable | |
| `body` | text nullable | |
| `caption` | string(60) nullable | yalnızca `snapshot` (el yazısı not) |
| `image_path` | string nullable | **opsiyonel** |
| `cta_text` | string nullable | |
| `cta_url` | string nullable | |

**Migration 3 (veri)** — mevcut her poster için tek slayt oluştur (`title, subtitle→body başına ekle?` → bkz. §7-1),
sonra `posters` üzerindeki `subtitle, body, image_path, badge_text, cta_text, cta_url` sütunlarını **hemen silme**;
bir sürüm boyunca dursun, sonraki commit'te düşürülsün (geri dönüş güvencesi).

Model:
- `Poster::slides()` → `hasMany(PosterSlide::class)->orderBy('sort')`.
- `getActive()` → `->with('slides')`; slaytı olmayan set aktif sayılmaz.
- `color_scheme` yalnızca `welcome` için anlamlı; diğer tiplerde yok sayılır.

> Not: `posters` tablosunda `store_id` yok — poster sistemi mağazaya bağlı değil, global. Bu planın
> kapsamı dışı (§7-3). Vurgu rengi frontend'de sayfanın mevcut `store.theme_color` değerinden alınır.

---

## 3. Admin (Filament) — `PosterResource`

- Form üstüne `Select::make('type')` (live). Tipe göre alan görünürlüğü:
  - `welcome`: tek slayt alanları düz form olarak (Repeater değil; `maxItems(1)`, `addable(false)`).
  - `story`/`snapshot`: `Repeater::make('slides')->relationship()->orderColumn('sort')`,
    `minItems(1)`, `maxItems(6)`, `reorderable`, `collapsible`, `itemLabel` = slayt başlığı.
  - `caption` alanı yalnızca `snapshot`'ta görünür.
  - `image_path` `FileUpload`: **required değil**; 1200 px, webp. Dosya adı repeater'da çakışmasın
    diye `poster-{poster_id|time}-{uuid}.webp` (mevcut başlık-slug yöntemi burada çakışır).
- Tablo: `type` rozeti + slayt sayısı kolonu; ilk slaytın görseli `ImageColumn`.
- Doğrulama: `story`/`snapshot` için 1–6 slayt; `welcome` için tam 1.

---

## 4. Frontend

`resources/js/Components/Posters/` altında:

- `PosterHost.jsx` — `WelcomePoster`'ın yerini alır (`Index.jsx:941`): `poster.type`'a göre bileşen seçer,
  gösterim koşulunu (§5) ve olayları (§6) tek yerde yönetir.
- `WelcomePopup.jsx` — mevcut `WelcomePoster.jsx` içeriği, ilk slaytı okur.
- `StoryPoster.jsx` — artifact Tip B: ilerleme çubukları, 3.4 sn otomatik, dokunma bölgeleri, ✕ sağ üstte.
  Görselsizse `theme_color` tonlu desen.
- `SnapshotStack.jsx` — artifact Tip F: yığın render (`translateY/scale/rotate`), fırlatma, nokta göstergesi,
  ✕ **aktif fotoğrafın siyah karesinin içinde** sağ üstte (kartın `d-shot` çocuğu; sabit piksel yok).
- Renkler CSS değişkeni `--store` (= `store.theme_color`) üzerinden; `color-mix` ile ton.
- `prefers-reduced-motion`: otomatik ilerleme kapanır, fırlatma anlık olur.
- Erişilebilirlik: ✕ için `aria-label="Kapat"`, story'de ilerleme çubukları `aria-hidden`.

---

## 5. Gösterim Kuralı (varsayılan — onay bekliyor, §7-2)

- Aynı anda tek set.
- Bir set, kapatılınca veya sonuna gelinince `localStorage`'a `poster_seen:{id}:{updated_at}` yazılır;
  aynı set aynı cihazda tekrar gösterilmez. Set düzenlenirse (`updated_at` değişirse) yeniden gösterilir.
- Gösterim gecikmesi mevcut 500 ms kalır. Google review popup'ı / anket popup'ı ile çakışmaması için
  poster açıkken diğerleri bekler (`Index.jsx`'te tek `posterOpen` state'i).

---

## 6. Analitik

Mevcut tek uç `POST /tracking/hit` kullanılır (`useTracking.trackEvent`); yeni tablo yok.

| type | model / id | meta | Tetik |
|---|---|---|---|
| `poster_view` | Poster | `{ "type": "story", "slides": n }` | Poster açılınca (oturumda set başına 1) |
| `poster_slide` | Poster | `{ "index": i }` | Her slayt görünür olunca (ilk slayt dahil) |
| `poster_close` | Poster | `{ "at": i, "via": "x"\|"end"\|"cta" }` | Kapanınca |

- `config/analytics.php` → `interaction_types` ve `interaction_meta` whitelist'ine üç tip eklenir
  (tanımsız tip 422 kuralı korunur); `TrackingHitValidationTest` güncellenir.
- Rapor (bu planın kapsamı dışı, ayrı commit): "kaçıncı slayta kadar bakıldı" huni widget'ı
  `BehaviorDashboard`'a eklenebilir.

---

## 7. Açık Sorular

1. Eski `subtitle` alanı slayt modelinde yok — `body`'nin başına mı eklensin, `badge_text` yanına mı, düşsün mü?
   *(Öneri: yeni modelde `subtitle` yok; migrate sırasında `body`'nin ilk satırı olarak birleştir.)*
2. Gösterim: "bir kere görülünce bir daha çıkmasın" (öneri) mı, "her oturumda" mı? Aynı anda tek set mi?
3. `posters` mağazaya bağlı değil (global). Çok şubeli kullanımda şube bazlı poster gerekecek mi?
   *(Bu planda yapılmaz; gerekirse `store_id` ayrı plan.)*

---

## 7b. Haftalık Takvim (eklendi)

`posters.schedule_days` (json, ISO gün 1=Pzt..7=Paz; boş = her gün), `schedule_from` / `schedule_to` (time).
- Saatler Europe/Istanbul. Başlangıç dahil, bitiş hariç. Bitiş < başlangıç ise gece yarısını geçen aralık;
  başladığı güne aittir (Cuma 22:00–02:00 → cumartesi 02:00'ye kadar sürer).
- Yalnızca bir saat girilmişse veya ikisi aynıysa saat penceresi yok sayılır (admin ikisini de zorunlu tutar).
- `starts_at`/`ends_at` tarih aralığıyla birlikte çalışır (ikisi de sağlanmalı). `getActive()` öncelik sırasına
  göre adayları alır, takvimi şu an uygun olan ilkini döner.
- Sayfa yüklenirken değerlendirilir; poster açıkken pencerenin bitmesi posteri kapatmaz.

---

## 8. Commit Sırası

1. **Migration'lar + model:** `type`, `poster_slides`, veri taşıma. `PosterSlide` model + `Poster::slides()`. Testler.
2. **Admin:** `PosterResource` tip seçimi + Repeater + doğrulama. Filament testi.
3. **Frontend altyapı:** `PosterHost` + `WelcomePopup` (davranış birebir aynı, sadece yeni veri şekli). Gösterim kuralı (§5).
4. **`StoryPoster`.**
5. **`SnapshotStack`.**
6. **Analitik:** üç olay + config + validation testi.
7. **Temizlik:** `posters` üzerindeki eski sütunları düşüren migration (canlıda 1 sürüm sonra).

## 9. Canlı Uygulama Notları

- Bu sunucuda ayrı dev/prod DB yok; `qr_menu_db` = production. Migration öncesi `storage/backups/` altına
  dump alınır ve bağlı DB açıkça teyit edilir (`tech_stack.md` kalıcı kuralı).
- Migration 3 (veri taşıma) idempotent yazılır: slaytı zaten olan poster atlanır.
- Frontend değişiklikleri için `npm run build` gerekir (commit → anında canlı; ayrı deploy adımı yok).
- Testler `qr_menu_test` üzerinde; dış servislere sızma `Http::preventStrayRequests()` ile kapalı.

## 10. Test Planı

- `Poster::getActive()`: slaytsız set atlanır, öncelik/tarih aralığı korunur.
- Migration 3: mevcut poster → 1 slayt, tekrar çalıştırınca çift oluşmaz.
- Filament: `welcome` 1 slayt, `story`/`snapshot` 2–6 slayt doğrulaması; görselsiz kayıt başarılı.
- Tracking: üç yeni tip kabul, tanımsız meta anahtarı reddedilir.
- Elle (tarayıcı): görselsiz + görselli her tip, ✕ konumu, `prefers-reduced-motion`, mobil dokunma.
