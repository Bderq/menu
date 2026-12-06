<?php

namespace App\Services\Mcp;

use App\Models\Store;
use Illuminate\Support\Collection;

class StoreResolver
{
    /**
     * @param  array<int, int|string>|string|null  $refs  id/slug listesi, "all" ya da null
     * @return array{stores: Collection<int, Store>, errors: list<string>, all: bool}
     */
    public function resolve(array|string|int|null $refs): array
    {
        $refs = $refs === null ? [] : (array) $refs;
        $refs = array_values(array_unique(array_map(fn ($r) => trim((string) $r), $refs)));

        if (in_array('all', array_map('strtolower', $refs), true)) {
            return ['stores' => Store::orderBy('id')->get(), 'errors' => [], 'all' => true];
        }

        $stores = collect();
        $errors = [];

        foreach ($refs as $ref) {
            $store = ctype_digit($ref)
                ? Store::find((int) $ref)
                : Store::where('slug', $ref)->first();

            if ($store) {
                $stores->put($store->id, $store);
            } else {
                $errors[] = "Mağaza bulunamadı: {$ref}";
            }
        }

        return ['stores' => $stores->values(), 'errors' => $errors, 'all' => false];
    }
}
