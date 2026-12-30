<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Support\ProductSheet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Import d'une liste de produits, en deux temps : plan() dit ce qui va se passer sans rien
 * écrire, apply() refait le même calcul et enregistre.
 *
 * Un produit est reconnu par son nom. Une ligne qui ne va pas bloque son produit entier
 * (jamais la moitié des tailles), pas le reste de la liste.
 */
class ProductImport
{
    /** @param  list<array{line:int, name:string, price:string, stock:string, choice:string, category:string, description:string}>  $rows */
    public function __construct(private Store $store, private array $rows) {}

    /**
     * @return array{
     *     new: list<array{line:int, name:string, category:string, description:string, variants:list<array{name:string, price:int, stock:?int}>}>,
     *     over: list<string>,
     *     known: list<array{line:int, name:string, product:Product, changes:list<string>, stock_changes:list<string>, category:string, description:string, variants:list<array>}>,
     *     same: int,
     *     errors: list<array{line:int, name:string, message:string}>,
     *     categories: list<string>}
     */
    public function plan(): array
    {
        [$groups, $errors] = $this->groups();
        $products = $this->store->products()->with('variants', 'category')->get()->groupBy(fn ($p) => ProductSheet::key($p->name));

        $new = $known = [];
        $same = 0;
        foreach ($groups as $key => $rows) {
            $read = $this->read($rows);
            if (! isset($read['problem'])) {
                $matches = $products->get($key);
                $read = $matches ? $this->compare($read, $matches) : $this->complete($read);
                if (isset($read['product']) && ! $read['changes'] && ! $read['stock_changes']) {
                    $same++;

                    continue;
                }
            }
            if (isset($read['problem'])) {
                $errors[] = ['line' => $read['line'], 'name' => $rows[0]['name'], 'message' => $read['problem']];
            } elseif (isset($read['product'])) {
                $known[] = $read;
            } else {
                $new[] = $read;
            }
        }

        $max = $this->store->maxProducts();
        $room = $max === null ? count($new) : max(0, $max - $products->flatten(1)->count());
        $over = array_column(array_slice($new, $room), 'name');
        $new = array_slice($new, 0, $room);

        $have = $this->store->categories->map(fn ($c) => ProductSheet::key($c->name));
        usort($errors, fn ($a, $b) => $a['line'] <=> $b['line']);

        return [
            'new' => $new, 'over' => $over, 'known' => $known, 'same' => $same, 'errors' => $errors,
            'categories' => collect($new)->pluck('category')->filter()->unique(fn ($c) => ProductSheet::key($c))
                ->reject(fn ($c) => $have->contains(ProductSheet::key($c)))->values()->all(),
        ];
    }

    /**
     * Enregistre. $update : prix, fiche et nouveaux choix des produits déjà là. $stock : leur stock
     * est remplacé par celui de la liste (à part : la liste peut dater d'avant les dernières ventes).
     *
     * @return array{added:int, updated:int}
     */
    public function apply(bool $visible, bool $update, bool $stock): array
    {
        return DB::transaction(function () use ($visible, $update, $stock) {
            // Même verrou que les commandes : aucune vente ne change le stock pendant l'import.
            Store::whereKey($this->store->id)->lockForUpdate()->first();
            $this->store->unsetRelation('categories');
            $plan = $this->plan();

            $slugs = $this->store->products()->pluck('slug')->flip()->map(fn () => true)->all();
            $categories = $this->store->categories->mapWithKeys(fn ($c) => [ProductSheet::key($c->name) => $c->id])->all();
            $category = function (string $name) use (&$categories) {
                return $name === '' ? null : $categories[ProductSheet::key($name)] ??= Catalog::categoryId($this->store, $name);
            };

            // De la dernière ligne à la première : les plus récents s'affichent en premier, la vitrine suit donc l'ordre de la liste.
            foreach (array_reverse($plan['new']) as $item) {
                $product = $this->store->products()->create([
                    'category_id' => $category($item['category']),
                    'name' => $item['name'],
                    'slug' => Catalog::uniqueSlug($this->store, $item['name'], $slugs),
                    'description' => $item['description'] ?: null,
                    'is_visible' => $visible,
                    'track_stock' => $item['variants'][0]['stock'] !== null,
                ]);
                Catalog::syncVariants($this->store, $product, array_map(fn ($v) => $v + ['id' => null], $item['variants']));
            }

            $updated = 0;
            foreach ($plan['known'] as $item) {
                if (! ($update && $item['changes']) && ! ($stock && $item['stock_changes'])) {
                    continue;
                }
                $product = $item['product'];
                $before = $product->variants->keyBy('id');
                // On n'applique que ce qui a été accepté : la fiche, le stock, ou les deux.
                $variants = collect($item['variants'])
                    ->filter(fn ($v) => $v['id'] || $update)
                    ->map(fn ($v) => $v['id'] ? [
                        'id' => $v['id'],
                        'name' => $before[$v['id']]->name,
                        'price' => $update ? $v['price'] : $before[$v['id']]->price,
                        'stock' => $stock ? $v['stock'] : $before[$v['id']]->stock,
                    ] : $v)->values();
                $tracked = $variants->contains(fn ($v) => $v['id'] && $v['stock'] !== null);
                $variants = $variants->map(fn ($v) => $v['id'] ? $v : ['stock' => $tracked ? (int) $v['stock'] : null] + $v);

                $product->fill(['track_stock' => $tracked] + ($update ? array_filter([
                    'category_id' => $category($item['category']),
                    'description' => $item['description'],
                ]) : []))->save();
                Catalog::syncVariants($this->store, $product, $variants->all());
                $updated++;
            }

            return ['added' => count($plan['new']), 'updated' => $updated];
        });
    }

    /** Lignes du même produit réunies. Nom écrit une seule fois (cellules fusionnées) : les choix d'en dessous le suivent. */
    private function groups(): array
    {
        $groups = $errors = [];
        $current = null;
        foreach ($this->rows as $row) {
            if ($row['name'] !== '') {
                $current = ProductSheet::key($row['name']);
            } elseif ($row['choice'] === '' || $current === null) {
                $errors[] = ['line' => $row['line'], 'name' => '', 'message' => 'il manque le nom du produit.'];

                continue;
            }
            $groups[$current][] = $row;
        }

        return [$groups, $errors];
    }

    /** Lit les nombres et vérifie les longueurs. Prix et stock vides restent null. */
    private function read(array $rows): array
    {
        $variants = [];
        foreach ($rows as $row) {
            $price = $row['price'] === '' ? null : ProductSheet::number($row['price']);
            $stock = $row['stock'] === '' ? null : ProductSheet::number($row['stock']);
            $key = ProductSheet::key($row['choice']);
            $problem = match (true) {
                mb_strlen($row['name']) > 150 => 'nom trop long (150 caractères au plus).',
                mb_strlen($row['choice']) > 80 => 'choix trop long (80 caractères au plus).',
                mb_strlen($row['category']) > 80 => 'catégorie trop longue (80 caractères au plus).',
                mb_strlen($row['description']) > 2000 => 'description trop longue (2 000 caractères au plus).',
                $row['price'] !== '' && $price === null => 'prix illisible (« '.mb_substr($row['price'], 0, 30).' »). Écrivez un nombre, ex. 350000.',
                $price === 0 => 'le prix est à 0.',
                $price > 10_000_000_000 => 'prix trop grand.',
                $row['stock'] !== '' && $stock === null => 'stock illisible (« '.mb_substr($row['stock'], 0, 30).' »). Écrivez un nombre, ex. 12.',
                $stock > 1_000_000 => 'stock trop grand.',
                $row['choice'] === '' && count($rows) > 1 => 'écrit '.count($rows).' fois. Pour des tailles ou des couleurs, remplissez la colonne « Choix ».',
                isset($variants[$key]) => 'le choix « '.$row['choice'].' » est écrit deux fois.',
                default => null,
            };
            if ($problem) {
                return ['problem' => $problem, 'line' => $row['line']];
            }
            $variants[$key] = ['name' => $row['choice'], 'price' => $price, 'stock' => $stock];
        }

        return [
            'line' => $rows[0]['line'],
            'name' => $rows[0]['name'],
            'category' => collect($rows)->pluck('category')->first(fn ($c) => $c !== '') ?? '',
            'description' => collect($rows)->pluck('description')->first(fn ($d) => $d !== '') ?? '',
            'variants' => array_values($variants),
        ];
    }

    /** Nouveau produit : prix obligatoire (celui d'une autre taille suffit), stock compté dès qu'il est donné une fois. */
    private function complete(array $item): array
    {
        $price = collect($item['variants'])->pluck('price')->first(fn ($p) => $p !== null);
        if ($price === null) {
            return ['problem' => 'il manque le prix.', 'line' => $item['line']];
        }
        if (count($item['variants']) > Product::MAX_VARIANTS) {
            return ['problem' => 'plus de '.Product::MAX_VARIANTS.' choix.', 'line' => $item['line']];
        }
        $track = collect($item['variants'])->contains(fn ($v) => $v['stock'] !== null);
        $item['variants'] = array_map(fn ($v) => [
            'name' => $v['name'] === '' ? 'Standard' : $v['name'],
            'price' => $v['price'] ?? $price,
            'stock' => $track ? (int) $v['stock'] : null,
        ], $item['variants']);

        return $item;
    }

    /** Produit déjà dans la boutique : ce que la liste changerait. Une case vide ne change rien. */
    private function compare(array $item, Collection $matches): array
    {
        $fail = fn (string $problem) => ['problem' => $problem, 'line' => $item['line']];
        if ($matches->count() > 1) {
            return $fail('plusieurs produits de votre boutique portent ce nom. Renommez-les d\'abord.');
        }
        /** @var Product $product */
        $product = $matches->first();
        $variants = $product->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'price' => $v->price, 'stock' => $v->stock])->all();
        $added = [];

        if ($item['variants'][0]['name'] === '') {
            $row = $item['variants'][0];
            if (count($variants) > 1 && $row['stock'] !== null) {
                return $fail('ce produit a plusieurs choix : donnez le stock de chacun, une ligne par choix.');
            }
            // Un prix sans choix vaut pour toutes les tailles.
            $variants = array_map(fn ($v) => ['price' => $row['price'] ?? $v['price'], 'stock' => $row['stock'] ?? $v['stock']] + $v, $variants);
        } else {
            $index = collect($variants)->map(fn ($v) => ProductSheet::key($v['name']))->flip();
            if (count($variants) === 1 && $variants[0]['name'] === 'Standard') {
                return $fail('ce produit n\'a pas de tailles ni de couleurs dans votre boutique. Ajoutez-les dans sa fiche.');
            }
            $first = collect($item['variants'])->pluck('price')->first(fn ($p) => $p !== null) ?? $variants[0]['price'];
            foreach ($item['variants'] as $row) {
                $i = $index->get(ProductSheet::key($row['name']));
                if ($i === null) {
                    $added[] = ['id' => null, 'name' => $row['name'], 'price' => $row['price'] ?? $first, 'stock' => $row['stock']];
                } else {
                    $variants[$i] = ['price' => $row['price'] ?? $variants[$i]['price'], 'stock' => $row['stock'] ?? $variants[$i]['stock']] + $variants[$i];
                }
            }
        }

        $all = [...$variants, ...$added];
        if (count($all) > Product::MAX_VARIANTS) {
            return $fail('plus de '.Product::MAX_VARIANTS.' choix.');
        }
        $counted = array_filter($variants, fn ($v) => $v['stock'] !== null);
        if ($counted && count($counted) < count($variants)) {
            return $fail('donnez le stock de tous les choix, ou d\'aucun.');
        }
        if (Product::bulkProblem($product->bulkList(), array_column($all, 'price'))) {
            return $fail('ce prix ne va pas avec ses prix de gros. Changez-le dans sa fiche.');
        }

        return [
            'product' => $product,
            'variants' => $all,
            'changes' => $this->changes($product, $variants, $added, $item),
            'stock_changes' => $this->difference($product, $variants, 'stock', 'Stock', fn ($n) => $n === null ? 'non suivi' : (string) $n),
        ] + $item;
    }

    /** @return list<string> */
    private function changes(Product $product, array $variants, array $added, array $item): array
    {
        $changes = $this->difference($product, $variants, 'price', 'Prix', fn ($n) => gnf($n, false));
        if ($added) {
            $changes[] = (count($added) > 1 ? 'Nouveaux choix : ' : 'Nouveau choix : ').implode(', ', array_column($added, 'name'));
        }
        if ($item['category'] !== '' && ProductSheet::key($item['category']) !== ProductSheet::key((string) $product->category?->name)) {
            $changes[] = 'Catégorie : '.$item['category'];
        }
        if ($item['description'] !== '' && $this->plain($item['description']) !== $this->plain((string) $product->description)) {
            $changes[] = 'Nouvelle description';
        }

        return $changes;
    }

    /** « Prix : 350 000 → 320 000 », ou le nombre de choix touchés s'ils ne changent pas tous pareil. */
    private function difference(Product $product, array $variants, string $field, string $label, callable $show): array
    {
        $before = $product->variants->keyBy('id');
        $changed = collect($variants)->filter(fn ($v) => $v[$field] !== $before[$v['id']]->{$field});
        if ($changed->isEmpty()) {
            return [];
        }
        $texts = $changed->map(fn ($v) => $show($before[$v['id']]->{$field}).' → '.$show($v[$field]))->unique();
        $named = $changed->count() === count($variants) && $texts->count() === 1 ? '' : ($changed->count() === 1 ? ' ('.$changed->first()['name'].')' : null);

        return [$label.($named === null ? ' : '.$changed->count().' choix changés' : $named.' : '.$texts->first())];
    }

    private function plain(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }
}
