<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Écritures communes à la fiche produit et à l'import d'une liste. */
class Catalog
{
    /** Crée, met à jour ou retire les variantes, et journalise les changements de stock. */
    public static function syncVariants(Store $store, Product $product, array $rows): void
    {
        $existing = $product->variants()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($rows) as $position => $row) {
            $variant = $row['id'] ? $existing->get($row['id']) : null;
            if ($row['id'] && ! $variant) {
                throw ValidationException::withMessages(['variants' => 'Une variante a été modifiée ailleurs. Rechargez la page.']);
            }

            $before = $variant?->stock;
            $attrs = ['name' => $row['name'], 'price' => $row['price'], 'stock' => $row['stock'], 'position' => $position];
            $variant ? $variant->update($attrs) : ($variant = $product->variants()->create($attrs));
            $kept[] = $variant->id;

            $delta = (int) $row['stock'] - (int) $before;
            if ($row['stock'] !== null && $delta !== 0) {
                StockMovement::create([
                    'store_id' => $store->id, 'variant_id' => $variant->id,
                    'delta' => $delta, 'reason' => $before === null ? 'restock' : 'adjust', 'author' => auth()->user()?->name,
                ]);
            }
        }

        $product->variants()->whereNotIn('id', $kept)->delete();
    }

    public static function categoryId(Store $store, ?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return $store->categories()->firstOrCreate(
            ['name' => $name],
            ['position' => (int) $store->categories()->max('position') + 1],
        )->id;
    }

    /** @param  ?array<string, true>  $taken  adresses déjà prises, pour un import (sinon la base est interrogée) */
    public static function uniqueSlug(Store $store, string $name, ?array &$taken = null): string
    {
        $base = Str::slug($name) ?: 'produit';
        $slug = $base;
        $i = 2;
        while ($taken === null ? $store->products()->where('slug', $slug)->exists() : isset($taken[$slug])) {
            $slug = $base.'-'.$i++;
        }
        if ($taken !== null) {
            $taken[$slug] = true;
        }

        return $slug;
    }
}
