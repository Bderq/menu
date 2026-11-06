<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Gizlilik ve Çerez Aydınlatma Metni</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #000; color: #fff; font: 15px/1.6 Inter, system-ui, sans-serif; }
        main { max-width: 760px; margin: 0 auto; padding: 24px 16px 64px; }
        h1 { font-size: 24px; line-height: 1.25; margin: 0 0 4px; }
        h2 { font-size: 17px; margin: 32px 0 8px; padding-top: 16px; border-top: 2px solid #ffb000; }
        p, li { color: #e5e5e5; }
        ul { padding-left: 20px; }
        a { color: #ffb000; }
        code { background: #1c1c1c; padding: 1px 5px; font-size: 13px; }
        .muted { color: #a3a3a3; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; font-size: 14px; }
        th, td { text-align: left; vertical-align: top; padding: 8px; border: 1px solid #333; }
        th { background: #141414; color: #ffb000; }
        .scroll { overflow-x: auto; }
    </style>
</head>
<body>
<main>
    <h1>Gizlilik ve Çerez Aydınlatma Metni</h1>
    <p class="muted">Son güncelleme: 6 Kasım 2026 · 6698 sayılı KVKK md. 10 kapsamında hazırlanmıştır.</p>

    <h2>1. Veri sorumlusu</h2>
    <p>Menüyü sunan mekâna göre veri sorumlusu şudur:</p>
    <div class="scroll">
        <table>
            <tr><th>Mekân</th><th>Veri sorumlusu</th><th>İletişim</th></tr>
            <tr>
                <td>Görükle Crash</td>
                <td>Crash Turizm ve Gıda Sanayi ve Ticaret LTD ŞTİ</td>
                <td><a href="mailto:crashtheroof16@gmail.com">crashtheroof16@gmail.com</a></td>
            </tr>
            <tr>
                <td>Floyd</td>
                <td>Kot Kafe Dayanıklı Tüketim Malzemeleri ve Gıda Sanayi LTD ŞTİ</td>
                <td><a href="mailto:crashtheroof16@gmail.com">crashtheroof16@gmail.com</a></td>
            </tr>
        </table>
    </div>

    <h2>2. Hangi veriyi, ne için, ne kadar süre işliyoruz?</h2>
    <div class="scroll">
        <table>
            <tr><th>Veri</th><th>Amaç</th><th>Süre</th></tr>
            <tr>
                <td><strong>Zorunlu çerez</strong> <code>qr_menu_visitor_id</code><br>Rastgele bir kimlik numarası.</td>
                @if (\App\Services\Members\Membership::enabled(request()))
                <td>Üye girişinizin bu cihazda hatırlanması (çıkış yapana kadar) ve çalan şarkıya verdiğiniz 👍/👎 oyu; kötüye kullanımın önlenmesi. Beğeni, anket ve Ses Ver üyelik hesabınıza bağlıdır. İstatistik için kullanılmaz.</td>
                @else
                <td>Beğeni, anket oyu, çalan şarkıya verdiğiniz 👍/👎 oyu ve mesaj limitinin çalışması; kötüye kullanımın önlenmesi. Sizi tanımak veya istatistik için kullanılmaz.</td>
                @endif
                <td>Tarayıcınızdan silene kadar. Sunucuda, oy/yorum kaydı yoksa son ziyaretten 180 gün sonra silinir.</td>
            </tr>
            <tr>
                <td><strong>Kimliksiz günlük sayım</strong><br>Günlük değişen bir kod. IP adresiniz, cihaz bilgileriniz ve parmak izi saklanmaz.</td>
                <td>Menünün günlük ziyaret ve ilgi sayıları (hangi kategori, ürün veya poster ne kadar açıldı).</td>
                <td>Günlük kod 15 gün sonra silinir. Geriye kişiye bağlı olmayan toplam sayılar kalır.</td>
            </tr>
            <tr>
                <td><strong>Ayrıntılı istatistik</strong> (yalnızca "Kabul Et" derseniz)<br>Çerez <code>qr_consent</code>, ziyaretçi kimliği, IP adresi, tarayıcı bilgisi ve cihaz parmak izi (fingerprint).</td>
                <td>Sizi tekrar gelişlerinizde tanıyarak daha ayrıntılı istatistik çıkarmak (ör. dönen ziyaretçi) ve Google yorum/anket gibi özellikleri gösterebilmek.</td>
                <td>Tercih 6 ay saklanır. Ziyaret ve etkileşim kayıtları 90 gün sonra silinir.</td>
            </tr>
            @if (\App\Services\Members\Membership::enabled(request()))
            <tr id="uyelik">
                <td><strong>Üyelik (Google ile giriş)</strong><br>Google hesabınızın kimlik numarası, adınız, e-posta adresiniz ve seçtiğiniz rumuz. Üyelik hesabınız Görükle ve Floyd'da ortaktır; üyelik verilerinin veri sorumlusu <strong>Crash Turizm ve Gıda Sanayi ve Ticaret LTD ŞTİ</strong>'dir.</td>
                <td>Ses Ver, beğeni ve anketin kişi başına çalışması, kötüye kullanımın önlenmesi (engelleme) ve işletmenin müdavimlerini tanıması. <strong>Adınızı ve e-postanızı yalnızca işletme yöneticileri görür</strong>, kimseyle paylaşılmaz. <strong>Rumuzunuz herkese açıktır:</strong> menüde ("Bu şarkıyı ___ istedi") ve mekânın bildirim grubunda görünür.</td>
                <td>Hesabınızı silene kadar. Menüde çekmece → "Profilim" → "Hesabımı sil" ile istediğiniz an silebilirsiniz; mesaj ve oylarınız kalır ama size bağlı olmaz.</td>
            </tr>
            @endif
            <tr>
                <td><strong>Mesaj / şarkı isteği</strong><br>Yazdığınız metin, IP adresi, zaman ve masa bilgisi.</td>
                <td>İsteğinizin mekâna iletilmesi ve kötüye kullanımın önlenmesi.</td>
                <td>İşletmenin talep kayıtları süresince.</td>
            </tr>
            <tr id="dart">
                <td><strong>Dart maçı verisi</strong> (dart skor modülünün açık olduğu mekânlarda)<br>Oda kodu, rumuz veya yazdığınız misafir adı, her okun bölgesi ve çarpanı, maç sonucu.</td>
                <td>Dart skorunu tutmak; maç bitince, en az iki üyenin oynadığı maçların üyenin kendi profilinde (yalnızca kendisine görünen) istatistiğe işlenmesi. Odadaki diğer oyuncular rumuzunuzu veya misafir adınızı görür.</td>
                <td>İstatistiğe işlenen maçlar üyelik sürdükçe saklanır; hesabınızı silerseniz maçtaki adınız "Eski üye" olur. Yarım kalan, iptal edilen ve istatistiğe işlenmeyen maçlar (misafirli veya tek üyeli maçlar dâhil) 30 gün sonra silinir.</td>
            </tr>
            <tr>
                <td><strong>Beğeni, anket oyu, şarkı oyu (👍/👎), Google yorum etkileşimi</strong></td>
                <td>Sonuçların hesaplanması ve işletmenin memnuniyet takibi.</td>
                <td>İşletme istatistiği olarak saklanır.</td>
            </tr>
        </table>
    </div>

    <h2>3. Hukuki sebep</h2>
    <ul>
        @if (\App\Services\Members\Membership::enabled(request()))
        <li><strong>Üyelik:</strong> üye olmayı seçtiğinizde kurulan hizmet ilişkisinin ifası (KVKK md. 5/2-c) ve kötüye kullanımın önlenmesindeki meşru menfaat (md. 5/2-f).</li>
        @endif
        <li><strong>Dart maçı verisi:</strong> skor tutma hizmetinin sunulması ve kötüye kullanımın önlenmesindeki meşru menfaat (KVKK md. 5/2-c ve 5/2-f; üyelik satırıyla aynı gerekçe).</li>
        <li><strong>Zorunlu çerez ve mesaj/oy işlemleri:</strong> istediğiniz hizmetin sunulması ve veri sorumlusunun meşru menfaati (KVKK md. 5/2-f). Bunlar için onay gerekmez.</li>
        <li><strong>Ayrıntılı istatistik ve parmak izi:</strong> yalnızca açık rızanızla (KVKK md. 5/1). "Reddet" derseniz bu veriler işlenmez; menü aynen çalışır.</li>
    </ul>

    <h2>4. Verilerin aktarılması</h2>
    <p>Verileriniz reklam amacıyla üçüncü kişilerle paylaşılmaz. Mesaj ve şarkı isteği özelliğinde, yazdığınız metin şu hizmetlere iletilebilir:</p>
    <ul>
        <li><strong>Telegram:</strong> isteğin mekânın bildirim grubuna iletilmesi{{ \App\Services\Members\Membership::enabled(request()) ? ' (üyeyseniz rumuzunuzla birlikte)' : '' }}.</li>
        <li><strong>Google (Gemini):</strong> şarkı isteğinin metinden algılanması.</li>
        <li><strong>Spotify:</strong> şarkının aranması ve çalma sırasına eklenmesi.</li>
    </ul>
    @if (\App\Services\Members\Membership::enabled(request()))
    <p>Google ile giriş yaptığınızda giriş işlemi Google üzerinden yapılır; Google bu işlem için kendi gizlilik politikasına göre ayrı veri sorumlusudur. Biz Google'dan yalnızca kimlik numaranızı, adınızı ve e-postanızı alırız.</p>
    @endif
    <p>Bu hizmetler yurt dışında bulunduğundan, bu özellikleri kullandığınızda metniniz yurt dışına aktarılmış olur. Mesajınıza kişisel bilgi yazmamanızı öneririz.</p>

    <h2>5. Haklarınız</h2>
    <p>KVKK md. 11 uyarınca verinizin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltme, silme veya yok etme, işlemeye itiraz etme ve zarar hâlinde tazminat isteme hakkına sahipsiniz. Başvurularınızı yukarıdaki e-posta adresine iletebilirsiniz; en geç 30 gün içinde yanıtlanır. Yanıttan memnun kalmazsanız Kişisel Verileri Koruma Kurulu'na şikâyet hakkınız saklıdır.</p>

    <h2>6. Rızayı geri alma</h2>
    <p>Tarayıcınızın site verilerini (çerezleri) silerek ayrıntılı istatistik tercihinizi sıfırlayabilirsiniz. Sonraki ziyaretinizde tercih yeniden sorulur.</p>
</main>
</body>
</html>
