<?php

namespace App\Mcp\Support;

use App\Models\User;
use Filament\Facades\Filament;

/**
 * Who counts as an MCP admin: anyone who can enter the Filament admin panel (User::canAccessPanel),
 * further narrowed by config('mcp_admin.allowed_emails') when that list is NOT empty.
 */
class McpAccess
{
    public static function allows(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return false;
        }

        $allowed = (array) config('mcp_admin.allowed_emails', []);

        return $allowed === [] || in_array(strtolower((string) $user->email), $allowed, true);
    }
}
