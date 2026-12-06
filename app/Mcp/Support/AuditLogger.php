<?php

namespace App\Mcp\Support;

use App\Models\McpAuditLog;
use App\Models\User;
use Illuminate\Support\Str;

class AuditLogger
{
    /** Onay token'ı sır sayılır; loga yazılmaz. */
    public static function cleanArguments(array $arguments): array
    {
        unset($arguments['confirmation_token']);

        return $arguments;
    }

    /** Önizlemeler de loglanır (changes boş). */
    public function preview(User $user, string $tool, array $arguments): McpAuditLog
    {
        return McpAuditLog::create([
            'batch_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'tool' => $tool,
            'action' => 'preview',
            'arguments' => self::cleanArguments($arguments),
            'changes' => [],
        ]);
    }
}
