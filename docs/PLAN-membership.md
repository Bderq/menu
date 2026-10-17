# PLAN: Üyelik — Google One Tap + Rumuz

> **Type:** WEB (Laravel 12 + React/Inertia + Filament v5)
> **Amaç:** Ses Ver, ürün beğenisi ve anketi üyeliğe bağlamak. Giriş tek dokunuş (Google One Tap),
> herkese görünen isim **rumuz**. Mekânın müdavim kültürünün (isim takma, SambaPOS'ta adisyonu o isimle
> açma) dijital hali: insanlara "kendileri olabilecekleri bir alan" ve aidiyet.
> **Durum (2026-09-28):** 8 adımın hepsi kodlandı, 164 test geçiyor (tek kırık eski `ProductCreateTest`). **Commitlenmedi, canlıya alınmadı** (migration çalışmadı, build/cache yenilenmedi) — bkz. §4. Google OAuth istemcisi oluşturuldu ve yayında
> (In production); `GOOGLE_CLIENT_ID` `.env` + `config/services.php`'de (config cache henüz yenilenmedi).
> **Kararlar:** `.memento/3_Sessions/decisions.md` → "2026-09-28 Kimliksiz üyelik" + "Üyelikte kimlik
> bilgisi saklanır (seçenek B)".

---

## 0. İlkeler

- **Menü ve fiyatlar asla girişe kapanmaz.** Üyelik yalnızca Ses Ver, ❤️ beğeni ve anket oyunu açar.
  Şarkı 👍/👎 ve Google review akışı üyeliksiz kalır.
- **Giriş, kişi kapalı bir özelliğe dokunduğunda** istenir; menü açılışında pencere yok. Giriş bitince
  bekleyen işlem (mesaj, beğeni, oy) **kendiliğinden** tamamlanır — kişi tekrar dokunmaz.
- **Rumuz herkese görünen tek isimdir.** Google'dan gelen ad/e-posta saklanır, **yalnızca admin** görür.
- **Oturum çıkış yapana kadar** sürer.
- **Hesap = kişi.** Limit, engel ve oy tekilliği `member_id`'ye bağlanır; aynı kişi iki cihazda olsa da
  bir beğeni/bir oy/günde 2 istek.
- **Telefon ile giriş ve Apple sonra.** Tablo buna hazır tasarlanır ama bu planda kodlanmaz.
- **KVKK:** `/gizlilik` güncellemesi üyelikle **aynı anda** canlıya çıkar.

---

## 1. Oturum modeli (neden yeni çerez yok)

Bugün her cihazda kalıcı, Laravel tarafından şifreli `qr_menu_visitor_id` çerezi var → `visitors` satırı.
Üyelik bunun üstüne kurulur:

- Giriş = o cihazın `visitors.member_id` alanını doldurmak. Çıkış = `null` yapmak.
- Çerez zaten "forever" ve şifreli (taklit edilemez) → "çıkış yapana kadar" oturum **bedavaya** gelir;
  ayrı session/remember token gerekmez.
- Çerez silinirse (gizli sekme, tarayıcı temizliği) kişi çıkmış olur; One Tap ile 2 sn'de geri döner.
- `TrackVisitor` zaten visitor'ı çözüyor → `$request->merge(['tracking_member_id' => ...])` ile üye de
  her istekte hazır olur. 10 sn'lik `now-playing` (TrackVisitor dışı) çerezden okur (mevcut
  `SongVoteService::visitorFromRequest` gibi).

---

## 2. Veri modeli

**Migration A — `members`**

| sütun | tip | not |
|---|---|---|
| `id` | bigint | |
| `google_sub` | string, unique, nullable | Google'ın değişmeyen kullanıcı kimliği. Telefon üyesinde null |
| `name` | string nullable | Google'dan, **yalnızca admin** |
| `email` | string nullable | Google'dan, **yalnızca admin** |
| `phone` | string unique nullable | **bu planda kullanılmaz** (sonraki aşama) |
| `nickname` | string(20) | görünen rumuz |
| `nickname_key` | string, unique | benzersizlik anahtarı: `mb_strtolower` + Türkçe İ/ı normalize + boşluk sıkıştırma |
| `nickname_changed_at` | timestamp nullable | günde 1 değişiklik kuralı |
| `banned_at` | timestamp nullable | sessiz ban |
| `last_seen_at` | timestamp nullable | |
| timestamps | | |

Profil fotoğrafı **saklanmaz** (gerek yok).

**Migration B — `visitors.member_id`** (nullable FK → members, `nullOnDelete`, index).

**Migration C — `reserved_nicknames`**

| sütun | tip | not |
|---|---|---|
| `nickname` / `nickname_key` | string / unique | admin'in müdavim için ayırdığı isim |
| `note` | string nullable | "Cuma akşamları gelen, bara oturan" gibi admin notu |
| `member_id` | FK nullable | atanınca dolar (atama = members.nickname'i bununla değiştirmek) |

**Migration D — üye bazlı tekillik**
- `votes.member_id` (nullable FK) + `unique(member_id, product_id)`.
- `poll_votes.member_id` (nullable FK) + `unique(poll_id, member_id)`.
- `guest_messages.member_id` (nullable FK, index).
- Eski satırlar `member_id = null` kalır, sayımlarda kaybolmaz. Postgres'te `NULL`'lar unique'i bozmaz.

**Modeller:** `Member` (`visitors()`, `guestMessages()`, `isBanned()`), `ReservedNickname`,
`Visitor::member()`.

---

## 3. Commit planı

### Commit #1 — Altyapı: tablolar + Google doğrulama + giriş/çıkış endpoint'i ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: bayrak `config/members.php` → `enforce` (`MEMBERS_ENFORCE`, varsayılan false); client_id da orada.
> Üye kimliği input'a değil request attribute'una (`TrackVisitor::VISITOR_ATTRIBUTE`) konur — body ile taklit edilemez.
> Testler: `tests/Feature/Members/MemberLoginTest.php` (11).
- `composer require firebase/php-jwt`. `GoogleIdTokenVerifier` servisi: Google JWKS
  (`https://www.googleapis.com/oauth2/v3/certs`) `Cache::remember` ile (Cache-Control süresi kadar)
  saklanır; `iss` ∈ {`accounts.google.com`, `https://accounts.google.com`}, `aud` = client_id, `exp`,
  `email_verified` kontrol edilir. (Socialite/`google/apiclient` gerekmez.)
- Migration A–D + modeller.
- Route'lar (TrackVisitor grubunda, `{store_slug}` catch-all'ından **önce**):
  - `POST /api/member/google` → token doğrula → `google_sub` ile bul/oluştur (ad/e-posta her girişte
    güncellenir) → mevcut visitor'a `member_id` yaz → `{member: {nickname|null, needs_nickname}}`.
    İlk girişte `nickname` boş → frontend rumuz ekranını açar.
  - `POST /api/member/logout` → visitor'ın `member_id`'sini null yap.
  - `GET` gerekmez: üye bilgisi Inertia prop'u olarak gelir (bkz. #3).
- Throttle: `member-login` (IP başına dakikada 10) — `AppServiceProvider`'a.
- **Engelli üye de giriş yapabilir** (sessiz ban; bkz. #4).
- **Test:** geçerli/geçersiz/süresi dolmuş/yanlış `aud` token (JWKS `Http::fake` + test anahtarıyla
  imzalanmış JWT), ilk giriş üye oluşturur, ikinci giriş aynı üyeyi bulur, çıkış bağı koparır,
  başka cihaz aynı üyeye bağlanır.

### Commit #2 — Rumuz ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: şube adları yalnızca **birebir** yasak ("Görükle" hayır, "Görükle Kedisi" evet); `crash`/`floyd`/personel kelimeleri her yerde.
> Kısa küfürler yalnızca tam kelime ("Sikke", "Gotik" geçer). Testler: `tests/Feature/Members/NicknameTest.php` (11).
- `NicknameService`:
  - `normalizeKey()` (Türkçe küçük harf, İ→i, I→ı, boşluk sıkıştırma, baş/son trim).
  - `validate()`: 3–20 karakter (grapheme), harf/rakam/boşluk/emoji serbest; yalnızca boşluk/sadece
    emoji olamaz; küfür listesi (`config/nicknames.php` → `banned_words`, içerir-kontrolü, normalize
    edilmiş hâlde) + yasaklı kelimeler (`personel`, `admin`, `garson`, `crash`, `floyd`, mağaza adları).
  - `isAvailable()`: `members.nickname_key` ve **atanmamış** `reserved_nicknames` ile çakışmamalı.
  - `suggest()`: sıfat + isim (+ gerekirse 2 hane) listesinden müsait bir öneri
    ("Gececi Kuzgun", "Plak Avcısı 42"). Listeler `config/nicknames.php`'de, mekân diline uygun.
- Endpoint'ler:
  - `GET /api/member/nickname/suggest` → öneri.
  - `GET /api/member/nickname/check?n=` → `{available, reason}` (yazarken canlı kontrol, debounce'lu).
  - `POST /api/member/nickname` → ilk seçim veya değişiklik. Değişiklik günde 1 (`nickname_changed_at`);
    ilk seçim bu sayaca girmez. Yarış durumu için unique index'e güven, `QueryException` → "Bu rumuz
    az önce alındı".
- **Test:** normalize (İstanbul/istanbul/ISTANBUL aynı), küfür/yasaklı, ayrılmış rumuz reddi, günde 1
  değişiklik, eşzamanlı aynı rumuz.

### Commit #3 — Menü tarafı: giriş kutusu, rumuz ekranı, "Merhaba ___" ✅ (2026-09-28, commitlenmedi; telefonda denenmedi — build alınmadı)
> Uygulama notu: `Components/Member/{MemberContext,LoginSheet,NicknameStep,Sheet,MemberStrip}.jsx`; `Menu/Index.jsx` default export'u
> `MemberProvider` ile sarar. Inertia prop'ları `membership{enabled,googleClientId}` + `member{nickname}`. Test: `MenuMemberPropsTest` (2).
- `MenuController@index` Inertia prop'u: `member: {nickname} | null` (ad/e-posta **gönderilmez**).
  `googleClientId` config'ten prop olarak.
- `resources/js/Hooks/useMember.js`: üye durumu + `requireMember(action)`:
  üye ve rumuzlu ise `action()`'ı hemen çalıştırır; değilse `pendingAction`'ı saklar, giriş akışını açar,
  akış bitince `pendingAction()`'ı çalıştırır.
- `resources/js/Components/Member/LoginSheet.jsx`:
  - Google Identity Services script'i (`https://accounts.google.com/gsi/client`) **yalnızca ihtiyaç
    anında** yüklenir (menü açılışını yavaşlatmasın).
  - Önce `google.accounts.id.prompt()` (One Tap); gösterilemezse (`isNotDisplayed/isSkippedMoment`)
    alt sayfada `renderButton` ile standart "Google ile devam et" butonu.
  - `use_fedcm_for_prompt: true`, `itp_support: true`, `cancel_on_tap_outside: false`, `context: 'use'`.
  - Metin: **"Rumuzun herkese görünür. Adın ve e-postan yalnızca işletmede kalır, kimseyle
    paylaşılmaz."** + `/gizlilik` linki.
  - Uygulama içi tarayıcı tespiti (Instagram/FBAN/FBAV/Line/… UA) → Google butonu yerine
    "Bu sayfayı tarayıcıda aç" yönlendirmesi (Google bu tarayıcılarda girişi engelliyor).
- `Member/NicknameStep.jsx`: hazır öneri dolu input, "🎲 Başka öner", canlı müsaitlik, "Devam".
- Çekmece (`MenuInteractionDrawer.jsx`): üstte "Merhaba **Plak Avcısı**" + küçük "Rumuzu değiştir" ·
  "Çıkış yap". Giriş yoksa hiçbir şey göstermez (davet yok, ısrar yok).
- Marka dili: `brand_voice.md` (sert köşe, offset gölge, `theme_color` vurgu).
- **Doğrulama:** gerçek telefonda (iPhone Safari + Android Chrome) One Tap, yedek buton, rumuz ekranı.

### Commit #4 — Ses Ver, beğeni ve anketi üyeliğe bağlamak ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: kapılar ve Ses Ver'in açılması **tek anahtara** bağlı: `MEMBERS_ENFORCE=true` + `config:cache` (yeniden build gerekmez;
> `SES_VER_ENABLED` sabiti kaldırıldı). Rumuzsuz üye **403** `requires_nickname` (409 anket "zaten oy verdin" ile çakışmasın diye).
> `throttle` framework önceliğiyle TrackVisitor'dan **önce** çalışır → limiter üyeyi çerezden çözer (`MemberService::fromCookie`).
> Giriş limiti cihaz başına 10/dk + IP başına 120/dk (tüm mekân tek wifi IP'si). Test: `MemberGateTest` (12).
- **Sunucu** — yeni `EnsureMember` middleware (TrackVisitor'dan sonra): üye yoksa **401**
  `{message, requires_member: true}`; rumuzu yoksa **409** `{requires_nickname: true}`.
  - `POST /api/{slug}/message` → `EnsureMember`. `guest_messages.member_id` yazılır.
  - `POST /tracking/vote` (❤️) → `EnsureMember`; `votes`'a `member_id` yazılır, tekillik `member_id`
    üzerinden (aynı üye iki cihazda iki beğeni yapamaz). Beğeni listesi (`likedProductIds`) üye varsa
    `member_id`'den gelir.
  - `POST /api/{slug}/polls/{poll}/vote` → `EnsureMember`; tekillik `(poll_id, member_id)`.
- **Limit:** `guest-message` limiter anahtarı `gm-member:{member_id}:{slug}` → günde 2 (değişmedi).
  IP başına 20/saat tavanı **kaldırılır** (artık kimlik gerçek; masa/wifi limiti istenmedi).
- **Sessiz ban:** engelli üyenin mesajı `guest_messages`'a yazılır (`is_suppressed`, admin görür) ama
  `ProcessGuestMessage` Telegram'a **göndermez**; yanıt normal 201. Beğeni/anket oyu da kabul edilmiş
  gibi döner ama sayılmaz (kayıt yazılmaz).
- **Frontend:** Ses Ver gönder, ❤️ ve anket seçeneği `requireMember(...)` ile sarılır;
  401/409 gelirse (eski sekme) aynı akış açılır. `SES_VER_ENABLED = true`.
- **Anket popup'ı** (`PollPopup.jsx`): popup yine herkese çıkar; seçeneğe dokunulunca giriş akışı,
  bitince oy otomatik gider. (Anketin "≥2 ziyaret" koşulu değişmez.)
- **Google review → Ses Ver** yönlendirmesi: düşük puan veren kişi Ses Ver'e düşünce de aynı giriş akışı.
- **Test:** üyesiz 401, rumuzsuz 409, üyeli 201; günde 3. istek 429; iki cihaz aynı üye → tek beğeni;
  engelli üye → 201 ama Telegram job'ı dispatch edilmez.

### Commit #5 — Telegram'da rumuz + "🚫 Engelle" ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: onay/geri alma yalnızca butonları değiştirir (`editMessageReplyMarkup`), metin aynı kalır. Callback `mb:{guest_message_id}:{a|y|n|-}`.
> Test: `TelegramMemberTest` (7).
- `GuestMessage::telegramTableLine()` yanına rumuz satırı: `👤 Plak Avcısı · Masa 5`.
  Şarkı isteği (`SongRequest::telegramText`) ve düz mesaj (`ProcessGuestMessage::plainText`) ikisinde de.
- Klavyeye ikinci satır: `🚫 Engelle` → callback `mb:{member_id}` → onay için aynı mesajda
  `Emin misin? ✅ Evet / ↩️ Vazgeç` (yanlış basma koruması). `TelegramCallbackHandler` yeni prefix'i
  tanır (`sq:` regex'i bozulmadan). Engelleyen Telegram kullanıcısının adı loglanır.
- Engelli üyenin mesajı hiç gelmediği için "Engeli kaldır" admin panelinden yapılır (#7).
- **Test:** callback ile ban, çift basma, bilinmeyen üye.

### Commit #6 — "Bu şarkıyı ___ istedi" ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: eşleşme Spotify `uri` ile (`formatTrackData`'ya `uri` eklendi); index migration D'de. Yanıt alanları
> `requested_by` + `requested_by_me`. Peek'te "NOW_PLAYING" yerine, çekmece başlığında altın etiket. Test: `RequestedByTest` (4).
- `now-playing` yanıtına `requested_by: "Plak Avcısı" | null`:
  aynı mağazada `status = queued`, `chosen_track_uri` şu an çalan track'in URI'si, `queued_at` son
  **6 saat** içinde olan en yeni `song_request` → `guestMessage.member.nickname`.
  Üye engelliyse veya üyesiz eski istekse `null`.
- 10 sn'de bir çağrılıyor → sorgu `(store_id, status, chosen_track_uri)` index'iyle; gerekirse
  track başına 30 sn cache.
- `NowPlayingPeek.jsx` + çekmecedeki çalan şarkı kartı: altında küçük "🎤 **Plak Avcısı** istedi".
  Kişinin kendi isteğiyse "🎤 **Senin isteğin** çalıyor".
- **Test:** eşleşen/eşleşmeyen URI, 6 saat sınırı, engelli üye → null.

### Commit #7 — Admin (Filament) ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: "Ses Ver mesajları" detay sayfası yerine `GuestMessageResource`'a üye filtresi + rumuz sütunu (engelli → 🚫 ikon).
> Prod'da Filament bileşenleri önbellekte: yeni menüler `php artisan filament:cache-components` (ya da `optimize`) sonrası görünür.
> Test: `MemberAdminTest` (6).
- `MemberResource` (menü grubu: "Müşteriler"):
  - Liste: rumuz, ad, e-posta, katılım tarihi, son görülme, istek sayısı, durum (aktif/engelli).
    Arama: rumuz/ad/e-posta. Filtre: engelli.
  - Aksiyonlar: **Engelle / Engeli kaldır**, **Rumuzu değiştir** (zorla; günde-1 kuralına takılmaz,
    uygunluk kontrolünden geçer), **Ayrılmış rumuz ata** (select → `reserved_nicknames`'ten).
  - Detay: son Ses Ver mesajları (bastırılanlar dahil, rozetle).
- `ReservedNicknameResource`: rumuz + not ekle/sil; atanmışsa kime atandığı.
- `GuestMessageResource` tablosuna rumuz sütunu.
- Mevcut `SongRequestStat` vb. widget'lara dokunulmaz.
- **Test:** Filament resource'ları için mevcut `PosterResourceTest` tarzında Livewire testleri.

### Commit #8 — KVKK + son kapılar (#4 ile **aynı deploy'da**) ✅ (2026-09-28, commitlenmedi)
> Uygulama notu: `/gizlilik`'teki üyelik satırları `@if(config('members.enforce'))` ile — bayrakla birlikte kendiliğinden görünür.
> "Hesabımı sil": çekmece → "Rumuz" sheet'inin altında, `DELETE /api/member`. Ayrılmış rumuz geri "bekliyor"a düşer.
- `/gizlilik` (`privacy.blade.php`): "Üyelik" bölümü — Google ile girişte **ad ve e-posta** alınır,
  amaç (hesap, kötüye kullanım önleme, işletmenin müşterisini tanıması), yalnızca işletme yöneticileri
  görür, üçüncü kişiyle paylaşılmaz, saklama süresi (hesap silinene kadar), hesabı silme yolu.
  Rumuzun herkese görünür olduğu açıkça yazılır. Google'ın ayrı veri sorumlusu olduğu notu.
- **Hesabı sil:** çekmecede "Çıkış yap"ın yanında küçük "Hesabımı sil" → onay → `members` satırı silinir
  (FK'lar `nullOnDelete`: mesaj/oy kalır, kişiye bağı kopar). KVKK silme hakkı için gerekli.
- `PrivacyPageTest`'e yeni metin kontrolleri.

---

### Ek — Profilim (yalnızca sahibine) ✅ (2026-09-28, commitlenmedi, build canlıya alınmadı)
- Karar: **kimse kimsenin profilini göremez** (decisions.md). `GET /api/member/profile` parametre almaz, hep oturumdaki üye.
- İçerik: rumuz, "___'den beri burada", sayılar (Ses Ver / çalan / beğeni), son 10 çalan istek, bu şubede beğenilen
  ürünler (dokununca ürün detayı), rumuzu değiştir / çıkış / hesabımı sil. Ziyaret sayısı bilerek yok
  (onaysız ziyaretler üyeye bağlanmıyor, sayı yanıltıcı olurdu).
- Çekmecedeki şerit artık tümüyle "Profilim" butonu; "Hesabımı sil" rumuz kutusundan profile taşındı.
- Test: `ProfileTest` (3).

### Ek — Canlıda test modu ✅ (2026-09-28, canlıda)
- `.env` → `MEMBERS_TEST_KEY`. `/{şube}?uyelik=<anahtar>` o tarayıcıya 30 günlük şifreli `qr_member_test` çerezi
  koyar ve temiz URL'ye yönlendirir; o tarayıcıda üyelik tamamen açık davranır. `?uyelik=kapat` çerezi siler.
- Tek karar noktası `App\Services\Members\Membership::enabled($request)` (= `members.enforce` || test çerezi):
  `EnsureMember`, menü prop'u, `/gizlilik`. Anahtarı değiştirmek/silmek tüm testçileri anında düşürür.
- Test: `MembershipTestModeTest` (5).

## 4. Deploy sırası (güncel)

Tüm kod `MEMBERS_ENFORCE` bayrağının arkasında; bayrak kapalıyken menü üyelik öncesiyle aynı davranır
(misafir beğeni/anket/Ses Ver yazımları `member_id`'ye dokunmaz — migration'dan önce de güvenli).

1. **Altyapıyı aç (davranış değişmez):**
   `php artisan migrate` → `npm run build` → `php artisan optimize` (config + route cache) →
   `php artisan filament:cache-components`. Admin'de "Üyeler" / "Ayrılmış Rumuzlar" menüleri çıkar;
   müdavim rumuzları bu aşamada ayrılabilir.
2. **Üyeliği aç:** `.env` → `MEMBERS_ENFORCE=true` → `php artisan config:cache`. Bu tek adım:
   Ses Ver'i açar, Ses Ver/beğeni/anketi üyeliğe bağlar, `/gizlilik` üyelik satırlarını gösterir.
   Geri almak: `MEMBERS_ENFORCE=false` + `config:cache`.
3. Canlıda iPhone Safari + Android Chrome ile uçtan uca: giriş (One Tap + yedek buton) → rumuz →
   Ses Ver → Telegram'da rumuz → Engelle → sessiz ban → şarkı çalınca "istedi"; Instagram içi tarayıcı uyarısı.

## 5. Açık sorular (koda başlamadan cevap gerekmez, varsayılanla ilerlenir)

1. **Rumuz tüm şubelerde tek** — varsayılan bu; kullanıcı onaylamadı, itiraz etmedi.
2. **"Crash", "Floyd" gibi mekân adları yasaklı mı?** Varsayılan: evet ("Crash Ali" gibi rumuzlar
   personel sanılmasın). İstenirse gevşetilir.
3. **Hesap silme** KVKK için eklendi (#8) — kullanıcının istediği bir şey değil, hukuki gereklilik.
4. **Mevcut beğeniler:** üye olmadan verilmiş ❤️'ler `member_id`'siz kalır ve sayımda durur. Giriş
   yapan kişinin o cihazdaki eski beğenileri üyeye **taşınır** (visitor_id eşleşmesi). Varsayılan bu.
5. **Engellenen kişinin anket/beğeni oyu** sessizce yok sayılır — varsayılan bu.

## 6. Sonraya bırakılanlar
Telefon/SMS ile giriş · Apple ile giriş · profil rozeti (ziyaret/çalan şarkı sayısı) · haftanın DJ'i ·
gönüllü bilgi paylaşımı karşılığı ödül (ayrı açık rıza) · SambaPOS adisyon adı ↔ rumuz eşleştirmesi ·
e-postaya kampanya (açık rıza + İYS).
