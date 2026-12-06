<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Erişim izni - {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; background: #f4f4f5; color: #18181b; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box; }
        @media (prefers-color-scheme: dark) { body { background: #18181b; color: #f4f4f5; } .card { background: #27272a !important; border-color: #3f3f46 !important; } .muted { color: #a1a1aa !important; } .box { background: #18181b !important; border-color: #3f3f46 !important; } .btn-deny { background: transparent !important; color: #f4f4f5 !important; border-color: #52525b !important; } }
        .card { width: 100%; max-width: 420px; background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; padding: 24px; box-sizing: border-box; }
        h1 { font-size: 20px; margin: 0 0 8px; text-align: center; }
        p { margin: 0 0 16px; line-height: 1.5; }
        .muted { color: #52525b; font-size: 14px; text-align: center; }
        .box { border: 1px solid #e4e4e7; background: #fafafa; border-radius: 8px; padding: 12px; font-size: 14px; margin-bottom: 20px; }
        .row { display: flex; gap: 12px; }
        .row form { flex: 1; }
        button { width: 100%; padding: 12px; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; border: 1px solid transparent; }
        .btn-ok { background: #d97706; color: #fff; }
        .btn-deny { background: #fff; color: #18181b; border-color: #d4d4d8; }
    </style>
</head>
<body>
<div class="card">
    <h1>Claude'un QR menü yönetimine erişmesine izin ver</h1>
    <p class="muted"><strong>{{ $client->name }}</strong> adlı uygulama menüyü senin adına yönetebilecek: ürün ve fiyatları sorgulama, fiyat değiştirme, ürünü pasife/aktife alma. Hiçbir kayıt silinmez; her değişiklik önizleme ve onay ister, kayıt altına alınır ve geri alınabilir.</p>

    <div class="box">
        <div class="muted" style="text-align:left;margin-bottom:4px">Giriş yapan hesap</div>
        <strong>{{ $user->email }}</strong>
    </div>

    <div class="row">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn-deny">Reddet</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="btn-ok">Onayla</button>
        </form>
    </div>
</div>
</body>
</html>
