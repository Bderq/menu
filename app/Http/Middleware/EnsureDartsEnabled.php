<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dart module answers 404 until a branch switches `stores.show_darts` on. Runs ahead of EnsureMember
 * so a branch without the module never reveals it, not even with a "log in" answer.
 */
class EnsureDartsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $store = Store::where('slug', $request->route('store_slug'))->first();

        abort_unless($store?->show_darts, 404);

        return $next($request);
    }
}
