<?php

namespace App\Console\Commands;

use App\Services\Darts\DartMatchService;
use Illuminate\Console\Command;

class CloseStaleDarts extends Command
{
    protected $signature = 'darts:close-stale';

    protected $description = 'Close dart rooms nobody touched for a while (lobby 30 min -> cancelled, running match 60 min -> unfinished). Rooms are also closed lazily when read, so this is a tidy-up, not the only path.';

    public function handle(DartMatchService $darts): int
    {
        $closed = $darts->closeStale();

        if ($closed > 0) {
            $this->info("Closed {$closed} stale dart room(s).");
        }

        return self::SUCCESS;
    }
}
