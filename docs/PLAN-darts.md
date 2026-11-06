# PLAN: Dart Skor Modülü — oda kur / odaya katıl, ok ok kayıt

> **Type:** WEB (Laravel 12 + React/Inertia + Filament v5, PostgreSQL)
> **Amaç:** Floyd'daki dart tahtası için, herkesin kendi telefonundan oynadığı bir skor tutucu.
> Oyunu birinin kurduğu **oda**ya diğerleri kodla katılır; her ok **tek tek** (bölge + çarpan)
> girilir, bust/çıkış/ortalama otomatik hesaplanır; biten maçlar üyelerin profiline işlenir.
> **Revizyon (2026-11-06): Dart yalnızca üyelere açık.** Bu yüzden §4.1'deki misafir adı kuralları, "Üye/Misafir"
> rozeti ve "misafirli maç sayılmaz" senaryoları artık yalnızca üyelik kapalıyken geçerli. Uygulama:
> `EnsureDartsEnabled` (bayrak kapalıysa 404, girişten önce) + `EnsureMember` (401/403 → giriş akışı) oda kurma/katılma
> rotalarında, banlı üye için 403 "Şu an dart oynayamazsın."; `DartHome` ad kutusunu yalnızca üyelik kapalıyken gösterir;
> rozet yalnızca misafiri işaretler. Hesabı silinen koltuğun maçı hâlâ sayılmaz (`counts_for_stats` ≥2 üye şartı).
> **Durum (2026-11-06):** Plan P0–P4 ve P6 uygulandı (bkz. git geçmişi `feat(darts)`), P5 (iki telefonla test) kullanıcıda. Etkileşimli taslak:
> [`docs/PLAN-darts-prototype.html`](PLAN-darts-prototype.html) (tarayıcıda aç; sunucusuz, tek sayfada
> "demo telefon" çubuğuyla çoklu cihazı taklit eder). Her ekranın davranışı oradan okunabilir.
> **Bu plan sıfırdan bir oturumda uygulanacak.** Önce `.memento/claude.md` → ilgili dosyalar okunur
> (özellikle `tech_stack.md` "Tek ortam" ve "Laravel cache'leri canlıda AÇIK" bölümleri).

---

## 0. Kararlar (kullanıcıyla netleşenler — tekrar tartışılmaz)

| # | Karar |
|---|---|
| 1 | **Tek cihaz modu yok.** Yalnızca **oda kur / odaya katıl**. Herkes kendi telefonundan, sırası gelince kendi okunu girer; diğerleri canlı izler. |
| 2 | **Her ok ayrı kaydedilir:** önce **sayı** (1–20, Bull, Iska), sonra **Tek / Double / Triple**. Çarpımı sistem yapar. Bull: Tek=25, Double=50, Triple yok. Iska: çarpan sormadan 0. |
| 3 | ~~Misafir katılabilir~~ → **REVİZE (2026-11-06): dart yalnızca üyelere açık** (Ses Ver gibi). Oda kurmak ve odaya katılmak için giriş + rumuz gerekir; girişsiz kişi bir düğmeye dokununca mevcut Google girişi açılır, bitince işlem kendiliğinden sürer. Misafir akışı yalnızca **üyelik kapalıyken** (geri alma durumu) yedek olarak durur: o durumda ad yazılır ve hiçbir şey kayda geçmez. |
| 4 | **Tek leg.** Best-of-3/5 sonra. |
| 5 | **Bitmemiş maç kayda geçmez.** Maç yalnızca biri çıkış yapınca "bitmiş" olur. Kurucu "Maçı bitir" derse, ya da oda zaman aşımına uğrarsa, ya da herkes ayrılırsa → **yarım** sayılır: galibiyet, maç sayısı, ortalama, rakip bazlı sayaç **hiçbirini etkilemez**. "Kalan skor en düşük olan kazanmış sayılsın" seçeneği **yok**. |
| 6 | **3–4 kişilik maçta biri çekilirse** diğerleri devam eder; sıra çekilen oyuncuyu atlar. Maç biri çıkış yaparsa biter ve sayılır; çekilen oyuncu "yenildi" yazılır. Geriye tek oyuncu kalırsa maç yarım olur. |
| 7 | **Rakip bazlı "kaça kaç" yalnızca 2 kişilik maçlardan** çıkar (3+ kişilik maç genel istatistiğe yazılır, rakip tablosuna yazılmaz). |
| 8 | **Kayda geçme şartı:** maç bitmiş **ve** içinde en az **2 farklı üye** var. (Aynı üye iki cihazla iki koltuk tutamaz.) |
| 9 | **Profil yalnızca sahibine görünür** (mevcut karar: "Profiller tamamen özel", decisions.md 2026-09-28). Rakip tablosu da yalnızca kendi profilinde. Başka birinin istatistiğine giden yol **yok**. |
| 10 | Senkron için **WebSocket yok**: sunucu otoriter, istemciler ~2 sn'de bir yoklar (mevcut `now-playing` ile aynı desen). |
| 11 | Modül **şube bazlı bayrakla** açılır (`stores.show_darts`, varsayılan kapalı) — önce Floyd. |

**Bu planın dışında (sonraya bırakıldı):** liderlik tablosu, Cricket, herkese açık profil, admin Filament
maç listesi, çoklu leg, oyuncu atma (kick), "çıkış önerisi" (170 altı), QR görseli üretmek.
Veri modeli bunların hepsine hazır tutulur (bkz. §2).

**Planın varsayımları (kullanıcı onaylamadıysa en başta teyit et):**
- ~~Misafir de oda kurabilir~~ → artık kuramaz: oda kurmak ve katılmak üyelik ister (revizyon, yukarıda).
- Floyd'da çekmecedeki **Anket sekmesi "Dart" sekmesiyle yer değiştirir** (üç sekme sığdığı için);
  diğer şubelerde Anket kalır. İstenirse `DrawerOpenStat` ile Anket'in kullanımına bakılabilir.
- Maç ekranı **ayrı sayfa**dır (`/{store_slug}/dart`); çekmece yalnızca oraya götürür.

---

## 1. Mimari özet

**Tek doğruluk kaynağı = `dart_throws` (ok kayıtları).** Skor, sıra, bust, çıkış, istatistik; hepsi bu
kayıtlar bir saf PHP sınıfından (`DartEngine`) **baştan oynatılarak** türetilir. Ayrı "kalan skor" sütunu
tutulmaz (tutarsızlık riski yok; geri al = son oku silip yeniden oynat). Bir maçta en fazla birkaç yüz ok
olur, yeniden oynatma ucuzdur.

```
Telefon ──POST throw──▶ DartMatchController ─▶ DartMatchService (kilit + doğrulama)
   ▲                                              │ insert dart_throws
   │ 2 sn'de bir GET state?since=version          ▼
   └──────────────────────────────  DartEngine::replay(settings, seats, throws) → DartState
```

- **Sunucu otoriter:** istemci "ok attım: segment, çarpan" der, kalanı/bust'ı sunucu hesaplar.
- **Sıra kontrolü sunucuda:** yalnızca sırası gelen koltuğun cihazı ok girebilir.
- **Eşzamanlılık:** her yazma işlemi bir DB transaction içinde maç satırına `lockForUpdate`; ok kaydı
  `unique(dart_match_id, turn_no, dart_no)` ile çift dokunuşa karşı ikinci kilit; istemci ayrıca
  `throw_count` (bildiği ok sayısı) yollar, uyuşmazsa **409 + güncel durum** döner.
- **Kimlik:** oyuncu = cihazdaki **fonksiyonel ziyaretçi** (`qr_menu_visitor_id` çerezi →
  `SongVoteService::visitorFromRequest`). Üye ise `visitor->member`. İstemciden gelen hiçbir id'ye güvenilmez.
- **Üyelik zorunlu değil:** `EnsureMember` bu rotalarda **kullanılmaz** (misafir oynayabilsin). Üye
  koltuğu yalnızca "giriş yapmış + rumuzu var" ise açılır.

---

## 2. Veri modeli (migration'lar)

Tek ortam kuralı: migration'lar `qr_menu_db` = production'a gider. Yedek + `migrate --force` (§9).

**Migration 1 — `stores.show_darts`** (boolean, default false). `show_tobacco_notice` migration'ı (`2026_09_19_100000_…`) örnek.

**Migration 2 — `dart_matches`**

| sütun | tip | not |
|---|---|---|
| `id` | bigint | |
| `store_id` | FK stores, cascade | |
| `code` | string(4) | 4 haneli oda kodu. **Aynı şubede `lobby`/`playing` durumdaki maçlar arasında benzersiz** (kısmi unique index: `where status in ('lobby','playing')`); bitenler kodu serbest bırakır |
| `status` | string | `lobby` \| `playing` \| `finished` \| `abandoned` \| `cancelled` (lobi kapandı) |
| `end_reason` | string nullable | `checkout` \| `host_ended` \| `stale` \| `all_left` |
| `mode` | smallint | 301 \| 501 |
| `double_out` | boolean | varsayılan true |
| `player_count` | smallint nullable | başlarken yazılır (rakip bazlı sayaç için "2 kişilik mi") |
| `winner_player_id` | FK dart_players nullable | |
| `counts_for_stats` | boolean default false | bitişte hesaplanır (§5) |
| `voided_at` | timestamp nullable | ileride admin "geçersiz say" için; şimdi yalnızca kolon |
| `version` | unsigned int default 0 | her yazmada +1; istemci `since` ile kıyaslar |
| `last_activity_at` | timestamp | bayat maç tespiti |
| `started_at`, `finished_at` | timestamp nullable | |
| timestamps | | |

İndeks: `(store_id, status)`, `(counts_for_stats)`.

**Migration 3 — `dart_players`** (koltuk)

| sütun | tip | not |
|---|---|---|
| `id` | bigint | |
| `dart_match_id` | FK, cascade | |
| `visitor_id` | FK visitors, **nullOnDelete** | koltuğun cihazı. `unique(dart_match_id, visitor_id)` |
| `member_id` | FK members nullable, **nullOnDelete** | üye ise; `unique(dart_match_id, member_id)` (NULL'lar unique'i bozmaz) |
| `name` | string(20) | rumuz ya da misafir adı (anlık görüntü). Üye silinirse "Eski üye"ye çevrilir (§7) |
| `seat_order` | smallint | 0 = kurucu; tur sırası |
| `is_host` | boolean | |
| `left_at` | timestamp nullable | çekildi / lobiden çıktı |
| `result` | string nullable | `won` \| `lost` \| `withdrew` — **bitişte** yazılır |
| `darts_thrown`, `points_scored`, `doubles`, `triples`, `bulls`, `misses`, `tons`, `max_turn`, `max_checkout`, `c180` | smallint/int | **bitişte** `DartEngine` çıktısından yazılan anlık görüntü; profil sorguları buradan toplar, yeniden oynatma gerekmez |
| timestamps | | |

**Migration 4 — `dart_throws`**

| sütun | tip | not |
|---|---|---|
| `id` | bigint | |
| `dart_match_id` | FK, cascade | |
| `dart_player_id` | FK dart_players, cascade | |
| `turn_no` | int | maç genelinde 1'den artan tur sayacı |
| `dart_no` | smallint | 1–3 |
| `segment` | smallint | 0 (ıska), 1–20, 25 (bull) |
| `multiplier` | smallint | 1–3 |
| `created_at` | timestamp | |

`unique(dart_match_id, turn_no, dart_no)`. **Skor, bust, çıkış saklanmaz** — `segment*multiplier`
ve oynatma ile hesaplanır. Geçerli kombinasyon: segment 0 → çarpan 1; segment 25 → çarpan 1 ya da 2.

**Modeller:** `DartMatch`, `DartPlayer`, `DartThrow` (Eloquent, `protected $guarded = []` projedeki gibi),
durum sabitleri `DartMatch::STATUS_*` (projede `SongRequest::STATUS_*` deseni var; `app/Enums` yalnızca iki
enum içeriyor — sabit ya da yeni enum, `SongRequest` desenini izle).

---

## 3. DartEngine — saf kural motoru (en kritik parça)

Konum: `app/Services/Darts/DartEngine.php` (+ `DartState` dönüş nesnesi). **Veritabanına dokunmaz**; girdi:
`mode`, `doubleOut`, koltuklar (`id`, `seat_order`, `left`), ok listesi → çıktı: `DartState`.

Kurallar (tek yerde, testle kilitli):
- Başlangıç skoru `mode`. Her ok: `değer = segment × çarpan`, `kalan' = kalan − değer`.
- **Bust:** `kalan' < 0` **ya da** (`doubleOut` ve `kalan' == 1`) **ya da** (`doubleOut` ve `kalan' == 0` ve çarpan ≠ 2).
  Bust'ta kalan **tur başındaki değere** döner, tur **hemen** biter (kalan oklar atılmaz), turdaki önceki
  okların puanı **geçersiz** sayılır (ok sayısına yine girer: ortalama = puan ÷ atılan ok × 3).
- **Çıkış:** `kalan' == 0` ve (`!doubleOut` ya da çarpan == 2; bullseye = segment 25 × 2 geçerli double).
  Çıkış yapan kazanır, maç `finished`.
- Tur: 3 ok ya da bust ile biter. Sıra `seat_order` sırasıyla, `left` olanlar **atlanarak** döner. Sırası
  gelen koltuk çekilmişse sıra bir sonrakine geçer (yarım turun okları istatistikte kalır, puanı sayılmaz).
- `DartState`: oyuncu başına `remaining`, `darts_thrown`, `points_scored`, `doubles` (bullseye hariç),
  `triples`, `bulls` (25 ve 50), `misses`, `tons` (≥100 tur), `max_turn`, `max_checkout`, `c180`;
  maç için `current_player_id`, `turn` (`darts[]`, `turn_points`, `start_remaining`), `status`
  (`playing`/`finished`), `winner_player_id`, **olay akışı** (`events[]`: 180, 100+ tur, bullseye,
  5/10/15/20. double, 3/6/9/12. triple, bust, çıkış — son 6 tanesi istemciye gider; deterministik,
  saklanmaz).
- Geçersiz ok (`segment`/`multiplier` kombinasyonu uygunsuz, sırası olmayan koltuk) motorda değil
  serviste reddedilir; motor yalnızca geçerli girdiyle çalışır.

**Birim testler (`tests/Unit/Darts/DartEngineTest.php`, veri sağlayıcılı tablo testi):**
bust (altına düşme, 1 kalma, double olmayan 0), çift/düz çıkış, bullseye çıkışı (D25), 3. okta bust,
bust'ta tur başı skora dönüş ve önceki okların puansızlığı, 3 ok sonrası sıra, çekilmiş koltuğu atlama,
sırası gelenin çekilmesi, 180, 100+, double/triple eşik olayları, ortalama formülü, **son oku silip
yeniden oynatınca (geri al) önceki durumun birebir dönmesi**.

---

## 4. API (Laravel, `routes/web.php` — mevcut `/api/{store_slug}/…` deseni)

Hepsi `Store::where('slug', …)->firstOrFail()` ve **`show_darts` kapalıysa 404**. Rotalar
`/{store_slug}` catch-all'ından **önce** ve `TrackVisitor` grubunun içinde tanımlanır; **yoklama (GET state)**
ve ok girişi `now-playing` gibi `->withoutMiddleware(TrackVisitor::class)` (her 2 sn'de ziyaret açmasın) ve
ziyaretçiyi çerezden çözer. Controller ince kalır; mantık `app/Services/Darts/DartMatchService.php`'de
(proje kuralı: iş mantığı `app/Services`).

| Yöntem + yol | Kim | İş |
|---|---|---|
| `GET /{store_slug}/dart` | herkes | Inertia sayfası `Dart/Index` (props: `store`, `membership`, `member`, `resumeCode`, `prefillCode` ← `?oda=`) |
| `POST /api/{slug}/dart/matches` | herkes | Oda kur: `name` (misafirse). Üye girişliyse rumuzu kullanılır. Kurucu koltuk 0. Zaten açık maçı varsa **409 + `resume_code`** |
| `POST /api/{slug}/dart/matches/join` | herkes | `code`, `name` (misafirse). Kurallar §4.1 |
| `GET /api/{slug}/dart/matches/{code}?since=N` | koltuk sahibi | `version == N` ise `{changed:false}`; değilse tam durum. Bayat maç burada **tembel** kapatılır |
| `PATCH …/{code}/settings` | kurucu, lobi | `mode` (301/501), `double_out` |
| `POST …/{code}/start` | kurucu, lobi, ≥2 oyuncu | `playing`, `player_count`, `started_at` |
| `POST …/{code}/throw` | sırası gelen | `segment`, `multiplier`, `throw_count` (409 uyuşmazsa) |
| `POST …/{code}/undo` | son oku atan **ya da** kurucu | son oku siler |
| `POST …/{code}/withdraw` | oyun içindeki herkes | koltuk `left_at` (kalan <2 ise `abandoned`/`all_left`) |
| `POST …/{code}/end` | kurucu | maçı `abandoned`/`host_ended` yapar; lobideyse `cancelled` |
| `POST …/{code}/leave` | lobideki herkes | koltuğu kaldırır; **kurucu çıkarsa lobi `cancelled`** |

### 4.1 Katılma kuralları
Kod 4 hane ve aynı şubede açık maç olmalı → yoksa 404 "Bu kodda açık oda yok". Maç `playing` ise 409
"Maç başlamış". 4 koltuk doluysa 409. Aynı üye ikinci kez katılamaz (`unique(match, member)`); aynı
cihaz zaten odadaysa mevcut koltuğa döner (yeniden bağlanma). **Misafir adı:** 2–20 karakter, kontrol
karakteri/HTML temizlenir, odada **aynı ad (büyük/küçük harf duyarsız) olamaz** ve **hiçbir üyenin rumuzuyla
(ya da ayrılmış rumuzla) çakışamaz** — taklit önlemi; normalizasyon için mevcut `NicknameService`'in
anahtar üretimini (`nickname_key`) kullan, API'sini okuyarak. Arayüzde her oyuncunun yanında **Üye / Misafir** rozeti.

### 4.2 Durum yanıtı (örnek; istemci buna göre çizer)
```json
{
  "changed": true, "version": 17,
  "match": {"code":"4821","status":"playing","mode":501,"double_out":true,"is_host":false,"me":2},
  "players": [{"id":1,"name":"kaan_37","member":true,"host":true,"left":false,
               "remaining":341,"avg":43.6,"doubles":2,"triples":3,"bulls":0,"misses":1}],
  "turn": {"player_id":2,"darts":[{"segment":20,"multiplier":3,"score":60}],"points":60,"start_remaining":401},
  "can_throw": true, "can_undo": false,
  "last_throw": {"player_id":1,"label":"D16"},
  "events": ["kaan_37 5. double okunu attı"],
  "winner_id": null
}
```
**Asla** `visitor_id`, e-posta, ad-soyad, `google_sub` dönmez (yalnızca rumuz/misafir adı ve rozet).

### 4.3 Hız sınırları (`AppServiceProvider::boot` içinde, mevcut örneklerin yanında)
Anahtar **ziyaretçi çerezi** (mekânın tamamı tek wifi IP'sini paylaştığı için IP **değil**; `guest-message`
yorumundaki gerekçe aynı). Önerilen: `dart-create` 5/10 dk, `dart-join` 20/dk, `dart-throw` 90/dk,
`dart-poll` 120/dk (2 sn'lik yoklama ≈ 30/dk). 429 yanıtları Türkçe JSON. **Limiter tanımları route
dosyasında değil `AppServiceProvider::boot`'ta olmalı** (decisions.md 2026-09-15 `route:cache` olayı).

---

## 5. Maç bitişi, istatistik anlık görüntüsü, bayat maçlar

**Bitişte (`DartMatchService::finalize`, aynı transaction):** `status=finished`, `end_reason=checkout`,
`finished_at`, `winner_player_id`; her koltuğa `result` (kazanan `won`, çekilen `withdrew`, kalanlar `lost`)
ve §2'deki sayaçlar **motor çıktısından** yazılır; `counts_for_stats = (≥2 farklı member_id) && voided_at null`.

**Rakip bazlı tablo** (profil): `counts_for_stats` ve `player_count = 2` olan maçlar → kendi koltuğum + diğer
koltuk; rakip adı **anlık** `members.nickname` (silinmişse "Eski üye"). 3+ kişilik maç yalnızca genel toplama girer.

**Profil ortalaması:** `Σ points_scored ÷ Σ darts_thrown × 3` (tüm sayılan maçlar).

**Bayat maç — tembel kapatma öncelikli:** `last_activity_at` her yazmada güncellenir. `lobby` ve 30 dk
hareketsiz → `cancelled`; `playing` ve 60 dk hareketsiz → `abandoned`/`stale`. Bu kontrol **okuma/katılma
sırasında** yapılır (zamanlayıcı çalışmasa da doğru). Ek olarak `php artisan darts:close-stale`
(dakikada bir) ve günlük `darts:prune` (04:40): `cancelled`/`abandoned` ve `counts_for_stats=false` maçlar
30 gün sonra silinir (ok kayıtları cascade). **Doğrulama adımı:** `routes/console.php`'de yalnızca
`analytics:prune` zamanlanmış; sunucuda `schedule:run` tetikleyicisinin gerçekten var olduğunu (`crontab -l`,
`systemctl list-timers`) kontrol et; yoksa kullanıcıya haber ver, tembel kapatma yine de çalışır.

---

## 6. Frontend

**Yeni sayfa:** `resources/js/Pages/Dart/Index.jsx`. `Menu/Index.jsx`'in sonundaki desen aynen: sayfa
`MemberProvider` ile sarılır (`membership.enabled`, `googleClientId`, `member` props'u `MenuController`'daki gibi
verilir) ki "Üyeyim" akışı `requireMember` ile giriş + rumuz adımını mevcut LoginSheet/NicknameStep üzerinden yapsın.
Sayfa çözümleme `import.meta.glob('./Pages/**/*.jsx')` ile otomatik.

**Bileşenler** (`resources/js/Components/Darts/`): `DartHome` (Oda kur / Odaya katıl), `DartLobby`
(kod büyük, ayarlar, oyuncu listesi, Paylaş = `/{slug}/dart?oda=KOD` linkini kopyala/`navigator.share`),
`DartLive` (oyuncu kartları, tur kutuları, giriş paneli, "Anlar", ok geçmişi), `DartResult`,
`useDartMatch` (yoklama + mutasyonlar). **Taslaktaki ekranlar ve metinler esas alınır**
(`docs/PLAN-darts-prototype.html`); onun JS motoru **taşınmaz** — kurallar yalnızca sunucuda.

- **Yoklama:** görünürken 2 sn, sekme gizliyken durdur; kendi mutasyonunun yanıtı durumu hemen günceller.
  404 → "Maç kapandı" ve ana ekrana. 409 → yanıtla gelen güncel durumu çiz.
- **Giriş paneli (kritik UX):** 1–20 + Bull + Iska ızgarası. Sayıya basınca üstte panel açılır:
  **Tek / Double / Triple** (altında hesaplanan puan); Bull'da Triple kapalı; Iska doğrudan gider; "Vazgeç"
  seçimi kaldırır. İstek sürerken butonlar kilitli (çift dokunuş yok).
- **Sırası olmayan:** canlı izler ("X okları kendi telefonundan giriyor"); `can_undo` ise "Son oku geri al".
- **Ekran uyanık:** maç `playing` iken `navigator.wakeLock.request('screen')`; reddedilirse sessizce geç.
- **Yeniden bağlanma:** sayfa açılışında sunucu bu cihazın açık maçını bulur (`resumeCode`) ve doğrudan oraya götürür.
- **Görsel dil:** projenin sert-kontur stili (`pub-gold`, `pitch-black`, `off-white`, `font-heading`/mono — token'lar
  `resources/css/app.css` `@theme`). `1_Rules/brand_voice.md`'yi oku. Mobil öncelikli, `framer-motion` gerekmez.
- **Çekmece girişi:** `MenuInteractionDrawer.jsx` — `store.show_darts` açıksa "Anket" sekmesi yerine
  **"Dart"** sekmesi (ikon `Target`); içeriği kısa açıklama + `/{slug}/dart`'a giden büyük buton. Sekme
  adı `trackEvent('drawer_open', …, {tab:'dart'})` ile izlenir (tab doğrulama listesi **yok**, `DrawerOpenStat`
  serbest metin okur). Bu dosyaya dokunmak **en sona** bırakılır (§9).
- **Filament:** `StoreForm`'a `Toggle::make('show_darts')` ("Dart skor modülü"), `show_tobacco_notice` gibi.

---

## 7. KVKK, gizlilik, kötüye kullanım

- **`/gizlilik` güncellemesi (`resources/views/privacy.blade.php`) modülle aynı anda canlıya çıkar.** Tabloya
  satır: *Dart maçı verisi* — oda kodu, rumuz/misafir adı, her okun bölgesi ve çarpanı, maç sonucu; amaç: skor
  tutma ve üyenin kendi profilinde istatistik; saklama: **sayılan maçlar üyelik sürdükçe, yarım/iptal maçlar
  30 gün**; hukuki sebep üyelik satırıyla aynı. `members.privacy_notice_version`'ı güncelle ve
  `PrivacyPageTest`'i genişlet (decisions.md 2026-10-17 kayıtlarını oku; metin avukata okutulacak maddesi
  `current_task.md`'de açık).
- **Silme hakkı:** `MemberController::destroy` üyeyi siler; `dart_players.member_id` `nullOnDelete` olur. Silmeden
  **önce** o üyenin koltuklarında `name = 'Eski üye'` yapılır (rumuz kimliği ifşa etmesin). Test et.
- **Profil gizliliği:** rakip tablosu ve istatistikler yalnızca `GET /api/member/profile` (kendi) üzerinden; `{member}`
  parametreli hiçbir rota eklenmez. Oyuncu kartında başkasının profiline link **yok**.
- **Kötüye kullanım:** ≥2 farklı üye şartı; aynı üye çift koltuk yok; limitler §4.3; skorlar oyuncu beyanıdır,
  hile tamamen engellenemez (kabul edilen risk) — `voided_at` kolonu admin'in sonradan geçersiz saymasına hazır.

---

## 8. Test planı

Komut (kritik — cache silinmez, aksi halde prod DB'yi gösterir ve `TestCase` reddeder):
`APP_CONFIG_CACHE=/nonexistent/c.php APP_ROUTES_CACHE=/nonexistent/r.php APP_EVENTS_CACHE=/nonexistent/e.php php artisan test`
`ProductCreateTest` HEAD'de zaten kırıktı (bu işle ilgisiz); yeni testler onu karıştırmaz. Mevcut
`tests/Feature/Members/Concerns/FakesGoogle` (`device()`, `fakeGoogle()`, `googleToken()`) üye girişi için yeniden kullanılır.

- **Unit:** `DartEngineTest` (§3 listesi).
- **Feature (`tests/Feature/Darts/`):** oda kur → katıl → ayar → başlat → ok → geri al → çıkış bütün akışı;
  yetki (sırası olmayan ok giremez, kurucu olmayan başlatamaz/ayar değiştiremez, yabancı cihaz durum okuyamaz);
  `throw_count` uyuşmazlığı 409; çift dokunuş (aynı `turn_no/dart_no`) ikinci kaydı eklemez;
  katılma kuralları (hatalı kod, dolu oda, başlamış maç, aynı üye iki cihaz, çakışan misafir adı, üye rumuzuyla
  çakışan misafir adı); `show_darts` kapalıyken tüm rotalar 404; kurucu lobiden çıkınca iptal; çekilme
  (3 kişilik devam, 2 kişilik yarım); **istatistik:** biten + ≥2 üye → sayılır, misafirli/tek üyeli/yarım →
  sayılmaz, rakip tablosu yalnızca 2 kişilik maçlardan; bayat maç tembel kapanır; `darts:prune`;
  üye silinince `Eski üye`; durum yanıtında kişisel veri sızmaması; gizlilik sayfası satırı.
- **Rate limit testleri** için mevcut `SongVoteTest`/`GuestMessage` testlerindeki deseni izle.
- Dış servis yok (Telegram/Gemini/Spotify dokunulmaz); yine de `Http::preventStrayRequests` global.
- JS test altyapısı yok → arayüz **gerçek iki telefonla** elle doğrulanır (§10).

---

## 9. Uygulama sırası ve canlıya alma güvenliği

**Önemli:** `/var/www/qr-menu` doğrudan canlıdır; dosya kaydetmek/commit anında canlıya çıkar. Güvenli
sıra: **önce yeni, hiçbir yerden çağrılmayan dosyalar** (migration, model, motor, servis, controller,
bileşenler) → en son **bağlama noktaları** (`routes/web.php`, `AppServiceProvider` limiter'ları,
`MenuInteractionDrawer.jsx`, `Menu` props). Route'lar `route:cache` yenilenene kadar zaten 404 verir; bayrak
kapalıyken arayüz görünmez. Başlamadan `git status` temiz olmalı (bu oturum başında temizdi); karışık
çalışma ağacı varsa ayır.

| Faz | İçerik | Commit önerisi |
|---|---|---|
| **P0** | Memento oku; `git status`; test paketi baseline'ı (`ProductCreateTest` dışında yeşil olmalı) | — |
| **P1** | Migration 1–4 (+ **yedek**, `migrate --force`), modeller, `DartEngine` + birim testleri | `feat(darts): kural motoru ve veri modeli` |
| **P2** | `DartMatchService`, controller'lar, rotalar, limiter'lar, feature testleri; bayrak mekanizması (`show_darts`, Filament toggle) | `feat(darts): oda, ok girişi ve yoklama API'si` |
| **P3** | Bitiş anlık görüntüsü, bayat maç (tembel + komut + prune + zamanlama), KVKK silme, `/gizlilik` | `feat(darts): maç kaydı, temizlik ve gizlilik` |
| **P4** | `Dart/Index.jsx` + bileşenler, çekmece "Dart" sekmesi, `npm run build`, `route:cache`/`config:cache` | `feat(darts): maç ekranı ve çekmece girişi` |
| **P5** | **İki gerçek telefonla Floyd'da test** (§10), sorun varsa düzelt, sonra Floyd'da `show_darts` aç | `fix(darts): …` |
| **P6** | **Profil:** `ProfileService`'e `darts` (maç, galibiyet, ortalama, en yüksek çıkış, 180, double/triple/bull/ıska toplamı, rakip bazlı kaça kaç) + `ProfileSheet.jsx` bölümü; yalnızca kendi profili | `feat(darts): profilde dart istatistikleri` |

P6 ayrılabilir: veri P3'ten itibaren kayda geçer, profil görünümü sonradan eklenebilir. Kullanıcı profil
görünümünü ertelemek isterse P1–P5 yine eksiksiz çalışır (maç sonu ekranı sonucu zaten gösterir).

**Her fazdan sonra:** testleri koş; migration içeren fazlarda önce `pg_dump -Fc qr_menu_db > backups/pre_darts_<ts>/db.dump`
(`backups/` içinde `pre_*` klasör deseni var), sonra `php artisan migrate --force`; yeni route/config sonrası
`php artisan route:cache` / `config:cache` (**test koşarken cache'i silme**, §8 komutu). Commit mesajlarında
projedeki biçim: `feat(darts): …` + oturum ek bilgisi (Co-Authored-By satırı).

---

## 10. Elle doğrulama senaryosu (P5 — iki telefon, ikisi de Floyd QR'ından)

1. Telefon A giriş yapmış üye: Oda kur → 4 haneli kod görünür. Telefon B misafir: kodla katıl → lobide iki isim, rozetler doğru.
2. B'de ayarlar kilitli, A'da değiştirilebilir. A "Maçı başlat" → B ekranı birkaç sn içinde maça geçer.
3. A'nın sırası: **sayı → Tek/Double/Triple** akışıyla 3 ok gir; B canlı izler, sıra B'ye geçer.
4. B'de bust üret (skoru aşan ok); skor tur başına döner. Çift çıkışta son okta Tek dene → bust; Double ile çıkış.
5. Geri al: son oku atan ve kurucu yapabilir, diğeri göremez.
6. Sayfayı yenile / sekmeyi kapat-aç → maç kaldığı yerden döner.
7. Üçüncü telefonla katıl, birini "çekil" yaptır → sıra atlanır; kurucu "Maçı bitir" → yarım, profile **yazılmadı**.
8. İki **üye** ile tam bir maç bitir → `dart_players` snapshot dolu, `counts_for_stats=true`; misafirli maçta false.
9. Wi-Fi/mobil veri kopup dönünce yoklama toparlıyor mu; ekran kendiliğinden kapanmıyor mu.
10. Hesap silme: koltuk adı "Eski üye" olmuş mu.

---

## 11. Riskler / notlar

- **Eşzamanlılık:** en büyük hata kaynağı. Tüm yazmalar transaction + `lockForUpdate`; `unique(turn_no,dart_no)` ve
  `throw_count` kontrolü birlikte çalışır. Bunun için paralel istek testi yaz (ikinci istek 409).
- **Yoklama yükü:** 4 oyuncu × 30 istek/dk — hafif; `{changed:false}` yanıtı küçük. Aynı anda çok oda olursa
  `version` kontrolünü önce ucuz bir `select version` ile yap, tam durumu yalnızca değişince kur.
- **Misafir hilesi:** istatistik yalnızca üyelere yazıldığı ve ≥2 üye şartı olduğu için sınırlı; yine de admin
  tarafı (`voided_at`) ileride gerekebilir.
- **Zamanlayıcı:** sunucuda `schedule:run` tetikleyicisi doğrulanmadan temizlik komutlarına güvenme; tembel kapatma asıl yol.
- **Üyelik kapalı/test modunda** (`Membership::enabled` false) herkes misafir olur ve hiçbir şey kayda geçmez — beklenen.
- **Rumuz herkese açık** bilgidir; oda içinde diğer oyuncuların rumuzunu görmek mevcut gizlilik kararlarıyla çelişmez.
  Ad-soyad/e-posta hiçbir yerde gösterilmez.
- Plan bittiğinde: `.memento/3_Sessions/decisions.md` ve `current_task.md` güncellenir (memento-close), ve sohbet temizlenir.
