<?php

use App\Http\Middleware\EnsureMcpAdmin;
use App\Http\Middleware\EnsureMcpPanelUser;
use App\Http\Middleware\McpForceJson;
use App\Mcp\Servers\AdminServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
| Yönetici MCP sunucusu + OAuth. MCP_ADMIN_ENABLED=false (varsayılan) iken bu dosya HİÇBİR rota kaydetmez
| (MCP, well-known, /oauth/*, `login` hepsi yok -> 404). Passport'un kendi rota kaydı AppServiceProvider'da
| kapatılmıştır; /oauth/* rotaları yalnızca burada, bayrak açıkken yüklenir.
| Bkz. docs/PLAN-admin-mcp.md ve config/mcp_admin.php.
*/
if (config('mcp_admin.enabled')) {
    // --- OAuth (claude.ai / mobil connector / MCP istemcileri): well-known metadata + dinamik istemci kaydı ---
    Mcp::oauthRoutes('oauth');

    Route::group([
        'as' => 'passport.',
        'prefix' => config('passport.path', 'oauth'),
        'namespace' => 'Laravel\Passport\Http\Controllers',
    ], base_path('vendor/laravel/passport/routes/web.php'));

    // Onay uç noktalarına, 'web' (oturum) middleware'inden SONRA çalışacak panel-kullanıcısı kontrolü ekle.
    // (Grup düzeyinde eklenseydi oturum başlamadan çalışır ve token uç noktasını da etkilerdi.)
    foreach (['authorize', 'approve', 'deny'] as $name) {
        Route::getRoutes()->getByName("passport.authorizations.{$name}")?->middleware(EnsureMcpPanelUser::class);
    }

    // Onay ekranı (Türkçe, resources/views/mcp/authorize.blade.php) AppServiceProvider::boot()'ta kayıtlıdır:
    // route:cache açıkken bu dosya çalışmaz, o yüzden buraya konmaz.

    // Passport, girişsiz kullanıcıyı route('login')'e yollar; projede o ad yok. Filament giriş ekranına yönlendir.
    // Passport istek adresini `redirect()->guest()` ile oturuma yazdığı için, giriş sonrası Filament
    // (redirect()->intended) kullanıcıyı OAuth yetkilendirme adresine geri getirir.
    Route::get('/mcp/login', fn () => redirect()->route('filament.admin.auth.login'))->name('login');

    // --- MCP uç noktası: Sanctum kişisel token (Claude Code) VEYA OAuth token (Passport 'api' guard) ---
    // Sanctum önce: Passport guard'ı tanımadığı bearer'ı Authorization başlığını boşaltır.
    Mcp::web('/mcp/admin', AdminServer::class)->middleware([
        McpForceJson::class,
        'auth:sanctum,api',
        EnsureMcpAdmin::class,
        'throttle:'.(int) config('mcp_admin.rate_limit_per_minute', 60).',1',
    ]);
}
