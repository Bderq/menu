<?php

/*
| Yönetici MCP sunucusu (docs/PLAN-admin-mcp.md).
|
| Güvenlik: `enabled` false iken routes/ai.php hiçbir rota kaydetmez (MCP, well-known, /oauth/*, login: hepsi 404).
|
| Kimlik doğrulama (iki yol, ikisi de /mcp/admin için geçerli):
|  - OAuth (laravel/passport): claude.ai, mobil connector ve OAuth destekleyen MCP istemcileri. İstemci
|    /.well-known/oauth-* ile keşfeder, /oauth/register ile kendini kaydeder, kullanıcı Filament giriş ekranında
|    panel e-posta/şifresiyle girer ve onay ekranında bağlantıyı onaylar. Scope: mcp:use.
|  - Sanctum kişisel token (`php artisan mcp:token <email>`): özel header gönderebilen istemciler (Claude Code) için yedek.
|
| Yönetici = Filament panel kullanıcısı (users tablosu, User::canAccessPanel). `allowed_emails` doluysa ayrıca
| yalnızca o e-postalar; boşsa tüm panel kullanıcıları.
*/

return [
    // Feature flag. Varsayılan KAPALI.
    'enabled' => (bool) env('MCP_ADMIN_ENABLED', false),

    // İsteğe bağlı kısıtlama: virgülle ayrılmış e-postalar (MCP_ADMIN_EMAILS). BOŞSA tüm panel kullanıcıları izinli.
    'allowed_emails' => array_values(array_filter(array_map(
        fn (string $email) => strtolower(trim($email)),
        explode(',', (string) env('MCP_ADMIN_EMAILS', ''))
    ))),

    // Önizleme -> uygulama onay token'ının geçerlilik süresi (dakika).
    'confirmation_ttl_minutes' => 10,

    // Tek çağrıda değişebilecek en fazla satır.
    'max_rows_per_call' => 200,

    // |değişim| bu yüzdeyi aşarsa allow_large_change=true gerekir.
    'large_change_percent' => 50,

    // mcp:token ile üretilen Sanctum token'ların ömrü (gün). null = süresiz. (OAuth token ömrü Passport'tadır.)
    'token_expires_days' => 90,

    // Token/kullanıcı başına dakikadaki istek sınırı.
    'rate_limit_per_minute' => 60,
];
