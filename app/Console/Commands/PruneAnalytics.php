<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune
        {--days=90 : Keep interactions and visits newer than this many days}
        {--visitors-days=180 : Keep visitors seen within this many days (older ones are removed only if they have no visits, votes or review records)}
        {--anon-days= : Keep anonymous (no-consent) daily visitors this many days; defaults to analytics.anonymous_visitor_days}
        {--dry-run : Report counts without deleting}';

    protected $description = 'Prune old analytics data (interactions, visits, orphan visitors). Google review interactions are kept: the review funnel widget reports all-time totals.';

    protected const CHUNK = 5000;

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $visitorDays = max($days, (int) $this->option('visitors-days'));
        $dryRun = (bool) $this->option('dry-run');

        $anonDays = max(1, (int) ($this->option('anon-days') ?: config('analytics.anonymous_visitor_days', 15)));
        $anonCutOff = now()->subDays($anonDays);

        $cutOff = now()->subDays($days);
        $visitorCutOff = now()->subDays($visitorDays);

        $steps = [
            'interactions' => DB::table('interactions')->where('created_at', '<', $cutOff),
            'visits' => DB::table('visits')->where('started_at', '<', $cutOff),
            // Visits survive (visits.visitor_id is nullOnDelete): only the daily hash goes.
            'anonymous_visitors' => DB::table('visitors')
                ->where('is_anonymous', true)
                ->where('last_seen_at', '<', $anonCutOff),
            'visitors' => DB::table('visitors')
                ->where('is_anonymous', false)
                ->where('last_seen_at', '<', $visitorCutOff)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('visits')->whereColumn('visits.visitor_id', 'visitors.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('votes')->whereColumn('votes.visitor_id', 'visitors.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('poll_votes')->whereColumn('poll_votes.visitor_id', 'visitors.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('song_votes')->whereColumn('song_votes.visitor_id', 'visitors.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('google_review_interactions')->whereColumn('google_review_interactions.visitor_id', 'visitors.id')),
        ];

        $summary = [];

        foreach ($steps as $table => $query) {
            // Detach the visits first instead of relying on an FK's ON DELETE SET NULL
            // (not every environment has that FK).
            if ($table === 'anonymous_visitors' && ! $dryRun) {
                DB::table('visits')->whereIn('visitor_id', (clone $query)->select('id'))->update(['visitor_id' => null]);
            }

            $summary[$table] = $dryRun ? $query->count() : $this->deleteInChunks($query);
            $this->info(sprintf('%s%s: %d', $dryRun ? '[dry-run] ' : '', $table, $summary[$table]));
        }

        Log::info('analytics:prune', ['dry_run' => $dryRun, 'days' => $days, 'visitors_days' => $visitorDays, 'anon_days' => $anonDays] + $summary);

        return self::SUCCESS;
    }

    protected function deleteInChunks(Builder $query): int
    {
        $total = 0;

        do {
            $deleted = (clone $query)->whereIn('id', (clone $query)->select('id')->limit(self::CHUNK))->delete();
            $total += $deleted;
        } while ($deleted > 0);

        return $total;
    }
}
