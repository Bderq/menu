<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class McpRevoke extends Command
{
    protected $signature = 'mcp:revoke {email : Yönetici e-postası}';

    protected $description = 'Kullanıcının tüm MCP (mcp-admin) token\'larını siler.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        if (! $user) {
            $this->error('Bu e-postayla kayıtlı kullanıcı yok.');

            return self::FAILURE;
        }

        // Yalnızca MCP token'ları; kullanıcının diğer token'larına dokunulmaz.
        $count = $user->tokens()->where('name', 'mcp-admin')->delete();

        $this->info("{$count} MCP token'ı iptal edildi.");

        return self::SUCCESS;
    }
}
