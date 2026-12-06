<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class McpToken extends Command
{
    protected $signature = 'mcp:token {email : Allow-list\'teki yönetici e-postası}';

    protected $description = 'Yönetici MCP sunucusu için Sanctum token üretir (düz token yalnızca bir kez gösterilir).';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (! in_array($email, (array) config('mcp_admin.allowed_emails', []), true)) {
            $this->error('Bu e-posta MCP_ADMIN_EMAILS listesinde yok. Önce .env\'e ekleyip config\'i yenileyin.');

            return self::FAILURE;
        }

        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        if (! $user) {
            $this->error('Bu e-postayla kayıtlı kullanıcı yok.');

            return self::FAILURE;
        }

        $days = config('mcp_admin.token_expires_days');
        $expiresAt = $days ? now()->addDays((int) $days) : null;

        $token = $user->createToken('mcp-admin', ['mcp:admin'], $expiresAt);

        $this->info('Token üretildi. Bir daha gösterilmeyecek, güvenli bir yere kaydedin:');
        $this->line($token->plainTextToken);
        $this->line($expiresAt ? 'Geçerlilik: '.$expiresAt->toDateTimeString() : 'Süresiz.');

        return self::SUCCESS;
    }
}
