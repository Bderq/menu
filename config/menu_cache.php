<?php

return [
    /*
    | Seconds the formatted public menu is cached per store (see App\Services\MenuCache).
    | 0 turns the cache off. Panel/MCP edits that go through Eloquent models clear it immediately;
    | this TTL is the worst-case delay for everything else (pivot syncs, mass updates, campaign schedules).
    */
    'ttl' => (int) env('MENU_CACHE_TTL', 30),
];
