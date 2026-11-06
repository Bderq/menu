<?php

namespace App\Console\Commands;

use App\Models\DartMatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneDarts extends Command
{
    protected $signature = 'darts:prune
        {--days=30 : Delete unfinished, cancelled and non-counting matches older than this many days}
        {--dry-run : Report the count without deleting}';

    protected $description = 'Delete dart matches that never made anyone\'s record (cancelled, unfinished, or finished without two members) after 30 days. Counted matches stay while the memberships do. Throws and seats go with them (cascade).';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $query = DartMatch::query()
            ->where('counts_for_stats', false)
            ->whereIn('status', [DartMatch::STATUS_CANCELLED, DartMatch::STATUS_ABANDONED, DartMatch::STATUS_FINISHED])
            ->where('updated_at', '<', now()->subDays($days));

        $count = $this->option('dry-run') ? $query->count() : $this->deleteAll($query);

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."dart matches: {$count}");
        Log::info('darts:prune', ['days' => $days, 'dry_run' => (bool) $this->option('dry-run'), 'matches' => $count]);

        return self::SUCCESS;
    }

    private function deleteAll($query): int
    {
        $total = 0;

        do {
            $deleted = (clone $query)->whereIn('id', (clone $query)->select('id')->limit(500))->delete();
            $total += $deleted;
        } while ($deleted > 0);

        return $total;
    }
}
