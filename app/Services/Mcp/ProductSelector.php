<?php

namespace App\Services\Mcp;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;

class ProductSelector
{
    /**
     * @param  array<int, int|string>|null  $productIds
     * @return array{products: Collection<int, Product>, errors: list<string>}
     */
    public function select(?array $productIds, ?int $categoryId): array
    {
        $errors = [];

        if ($productIds !== null && $productIds !== []) {
            $ids = array_values(array_unique(array_map('intval', $productIds)));
            $products = Product::whereIn('id', $ids)->orderBy('id')->get();

            foreach (array_diff($ids, $products->pluck('id')->all()) as $missing) {
                $errors[] = "Ürün bulunamadı: {$missing}";
            }

            return ['products' => $products, 'errors' => $errors];
        }

        if ($categoryId !== null) {
            if (! Category::whereKey($categoryId)->exists()) {
                return ['products' => collect(), 'errors' => ["Kategori bulunamadı: {$categoryId}"]];
            }

            return [
                'products' => Product::whereIn('category_id', $this->categoryTreeIds($categoryId))->orderBy('id')->get(),
                'errors' => [],
            ];
        }

        return ['products' => collect(), 'errors' => ['Ürün seçilmedi: product_ids veya category_id verin.']];
    }

    /** Kategori + tüm alt kategorilerinin id'leri (ana -> grup -> alt grup). */
    public function categoryTreeIds(int $categoryId): array
    {
        $ids = [$categoryId];
        $frontier = [$categoryId];

        while ($frontier !== []) {
            $frontier = Category::whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = array_merge($ids, $frontier);
        }

        return array_values(array_unique($ids));
    }
}
