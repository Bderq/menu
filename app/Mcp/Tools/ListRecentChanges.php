<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\PlanRenderer;
use App\Services\Mcp\CatalogQueryService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListRecentChanges extends Tool
{
    protected string $name = 'list_recent_changes';

    protected string $title = 'Son değişiklikler';

    protected string $description = 'Audit logdaki son uygulanan/geri alınan değişiklik batch\'lerini listeler (kim, ne zaman, kaç satır, geri alındı mı). Geri alma için batch_id buradan alınır.';

    public function schema(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(30)->description('Kaç kayıt (≤30).')->default(10)];
    }

    public function handle(Request $request, CatalogQueryService $svc): Response
    {
        $d = $request->validate(['limit' => ['nullable', 'integer', 'min:1']]);
        $rows = $svc->recentChanges((int) ($d['limit'] ?? 10));

        if ($rows->isEmpty()) {
            return Response::text('Kayıtlı değişiklik yok.');
        }

        return Response::text($rows->map(fn ($l) => sprintf('- `%s` · %s · %s · %s · %d satır%s',
            $l->batch_id, $l->created_at->toDateTimeString(), PlanRenderer::clean($l->user?->name ?? '?'),
            $l->tool.($l->action === 'revert' ? ' (GERİ ALMA)' : ''), count((array) $l->changes),
            $l->reverted_at ? ' · GERİ ALINDI '.$l->reverted_at->toDateTimeString() : ''))->implode("\n"));
    }
}
