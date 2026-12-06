<?php

use App\Http\Middleware\EnsureMcpAdmin;
use App\Http\Middleware\McpForceJson;
use App\Mcp\Servers\AdminServer;
use Laravel\Mcp\Facades\Mcp;

/*
| Yönetici MCP sunucusu. MCP_ADMIN_ENABLED=false (varsayılan) iken rota HİÇ kaydedilmez -> 404.
| Bkz. docs/PLAN-admin-mcp.md ve config/mcp_admin.php.
*/
if (config('mcp_admin.enabled')) {
    Mcp::web('/mcp/admin', AdminServer::class)->middleware([
        McpForceJson::class,
        'auth:sanctum',
        EnsureMcpAdmin::class,
        'throttle:'.(int) config('mcp_admin.rate_limit_per_minute', 60).',1',
    ]);
}
