<?php

namespace App\Filament\Widgets;

use App\Models\GoogleReviewInteraction;
use App\Models\Store;
use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Rewrite of the old GoogleReviewStatsWidget (§3.4) — aralık + şube filtreli,
 * kişi bazlı (distinct visitor), and reads the funnel the §3 fix actually
 * produces: "accepted" no longer gets silently overwritten to "dismissed" on
 * the Google-redirect path (§3.1), and "cevapsız" (never responded at all)
 * is its own bucket instead of being folded into "dismissed" (§3.3).
 */
class GoogleReviewFunnel extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 20;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        // A single store selected with no review URL configured — the popup
        // never fires for it, so the funnel would just be all zeros. Say so
        // plainly instead of showing a misleading empty funnel.
        if ($range->storeId) {
            $store = Store::find($range->storeId);
            if ($store && ! $store->google_review_url) {
                return [
                    Stat::make('Google Review Hunisi', 'Pasif')
                        ->description($store->name.' için google_review_url tanımlı değil — popup hiç gösterilmiyor')
                        ->descriptionIcon('heroicon-o-x-circle')
                        ->color('gray'),
                ];
            }
        }

        $base = GoogleReviewInteraction::query()
            ->whereBetween('showed_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId));

        $shows = (clone $base)->distinct()->count('visitor_id');
        $accepted = (clone $base)->where('status', 'accepted')->distinct()->count('visitor_id');
        $redirected = (clone $base)->where('google_redirected', true)->distinct()->count('visitor_id');
        $rejected = (clone $base)->where('status', 'rejected')->distinct()->count('visitor_id');
        $feedbackSubmitted = (clone $base)->where('feedback_submitted', true)->distinct()->count('visitor_id');
        // "Cevapsız": showed ama hiçbir butona (Evet/Hayır/X) basılmadı —
        // status hâlâ 'showed', responded_at hiç yazılmadı. Bilerek kapatılan
        // ('dismissed', X'e basılan) ile karıştırılmıyor.
        $unanswered = (clone $base)->where('status', 'showed')->whereNull('responded_at')->distinct()->count('visitor_id');

        $rate = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0.0;

        return [
            Stat::make('Gösterim', $shows)
                ->description($range->label().' · benzersiz kişi')
                ->descriptionIcon('heroicon-o-eye')
                ->color('gray'),
            Stat::make('Evet Dedi', $accepted)
                ->description('Gösterimin %'.$rate($accepted, $shows)."'i")
                ->descriptionIcon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make("Google'a Gitti", $redirected)
                ->description('Evet diyenlerin %'.$rate($redirected, $accepted)."'i — gerçek dönüşüm")
                ->descriptionIcon('heroicon-o-arrow-top-right-on-square')
                ->color('success'),
            Stat::make('Hayır Dedi', $rejected)
                ->description('Gösterimin %'.$rate($rejected, $shows)."'i")
                ->descriptionIcon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make("Ses Ver'e Yazdı", $feedbackSubmitted)
                ->description('Hayır diyenlerin %'.$rate($feedbackSubmitted, $rejected)."'i — olumsuz dönüşüm")
                ->descriptionIcon('heroicon-o-chat-bubble-left-right')
                ->color('primary'),
            Stat::make('Cevapsız', $unanswered)
                ->description('Gösterimin %'.$rate($unanswered, $shows).'\'i — hiçbir butona basmadı')
                ->descriptionIcon('heroicon-o-minus-circle')
                ->color('warning'),
        ];
    }
}
