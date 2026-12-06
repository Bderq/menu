<?php

/*
| Yönetici MCP sunucusu (docs/PLAN-admin-mcp.md).
|
| Güvenlik: `enabled` false iken routes/ai.php hiçbir rota kaydetmez (endpoint 404 verir).
| Bearer-token yalnızca Claude Code gibi özel header destekleyen istemcilerde çalışır;
| claude.ai / mobil "custom connector" OAuth ister (Faz 2: laravel/passport + Mcp::oauthRoutes()).
*/

return [
    // Feature flag. Varsayılan KAPALI.
    'enabled' => (bool) env('MCP_ADMIN_ENABLED', false),

    // Virgülle ayrılmış yönetici e-postaları (MCP_ADMIN_EMAILS). Listede olmayan kullanıcı 403 alır.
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

    // mcp:token ile üretilen token'ların ömrü (gün). null = süresiz.
    'token_expires_days' => 90,

    // Token başına dakikadaki istek sınırı.
    'rate_limit_per_minute' => 60,
];
