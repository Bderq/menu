<?php

namespace App\Console\Commands;

use App\Mcp\Support\McpAccess;
use App\Models\User;
use Illuminate\Console\Command;

class McpToken extends Command
{
    protected $signature = 'mcp:token {email : Allow-list\'teki yönetici e-postası}';

    protected $description = 'Yönetici MCP sunucusu için Sanctum kişisel token üretir (header destekleyen istemciler için yedek yol; claude.ai/mobil OAuth kullanır) (düz token yalnızca bir kez gösterilir).';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        if (! $user) {
            $this->error('Bu e-postayla kayıtlı kullanıcı yok.');

            return self::FAILURE;
        }

        if (! McpAccess::allows($user)) {
            $this->error('Bu kullanıcı MCP yöneticisi değil (panel erişimi yok ya da MCP_ADMIN_EMAILS listesinde değil).');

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
