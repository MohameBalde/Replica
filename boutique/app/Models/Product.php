<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Product extends Model
{
    use HasFactory;

    /** « Plus que N » et alerte de l'Accueil à partir de ce stock. */
    public const LOW_STOCK = 3;

    /** Choix (tailles, couleurs) par produit. */
    public const MAX_VARIANTS = 30;

    /** Suppléments payants par produit (ex. flocage), et longueur du texte demandé au client. */
    public const MAX_ADDONS = 10;

    public const ADDON_TEXT_MAX = 60;

    /** Paliers de prix de gros par produit, et quantité la plus grande d'un palier. */
    public const MAX_BULK = 3;

    public const BULK_MAX_QUANTITY = 999;

    protected $fillable = ['category_id', 'name', 'slug', 'description', 'is_visible', 'track_stock', 'addons', 'bulk_prices', 'position'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'track_stock' => 'boolean', 'addons' => 'array', 'bulk_prices' => 'array'];
    }

    /**
     * Suppléments du produit, indexés par leur clé (stable quand le commerçant les renomme).
     * text = consigne du texte demandé au client (ex. « Nom et numéro »), ou null.
     *
     * @return Collection<string, array{key:string, name:string, price:int, text:?string}>
     */
    public function addonList(): Collection
    {
        return collect($this->addons ?? [])
            ->filter(fn ($a) => is_array($a) && filled($a['key'] ?? null) && filled($a['name'] ?? null))
            ->map(fn ($a) => ['key' => (string) $a['key'], 'name' => (string) $a['name'], 'price' => (int) ($a['price'] ?? 0), 'text' => filled($a['text'] ?? null) ? (string) $a['text'] : null])
            ->keyBy('key');
    }

    /**
     * Prix de gros, du plus petit nombre au plus grand. Le nombre se compte sur tout le
     * produit : 2 en M et 4 en L font 6.
     *
     * @return list<array{min:int, price:int}>
     */
    public function bulkList(): array
    {
        return collect($this->bulk_prices ?? [])
            ->filter(fn ($t) => is_array($t) && (int) ($t['min'] ?? 0) > 1 && (int) ($t['price'] ?? 0) > 0)
            ->map(fn ($t) => ['min' => (int) $t['min'], 'price' => (int) $t['price']])
            ->sortBy('min')->values()->all();
    }

    /** Prix d'une pièce (sans supplément) quand le client prend $quantity pièces de ce produit. Jamais plus cher que le prix normal. */
    public function unitPrice(Variant $variant, int $quantity): int
    {
        $tier = collect($this->bulkList())->last(fn ($t) => $quantity >= $t['min']);

        return $tier ? min($variant->price, $tier['price']) : $variant->price;
    }

    /** Palier suivant, s'il fait vraiment baisser le prix et s'il reste assez de stock pour l'atteindre. */
    public function nextBulk(Variant $variant, int $quantity): ?array
    {
        $now = $this->unitPrice($variant, $quantity);
        $stock = $this->totalStock();

        return collect($this->bulkList())->first(fn ($t) => $t['min'] > $quantity && $t['price'] < $now && ($stock === null || $stock >= $t['min']));
    }

    /**
     * Ce qui ne va pas dans des paliers, ou null. Un seul prix normal pour tous les choix :
     * sinon un même prix de gros vaudrait pour un petit et un grand format.
     *
     * @param  list<array{min:int, price:int}>  $tiers
     * @param  list<int>  $prices  prix normal de chaque choix
     */
    public static function bulkProblem(array $tiers, array $prices): ?string
    {
        if ($tiers === []) {
            return null;
        }
        if (count(array_unique($prices)) > 1) {
            return 'Les prix de gros demandent le même prix normal pour tous les choix.';
        }
        $last = ['min' => 1, 'price' => (int) max($prices)];
        foreach (collect($tiers)->sortBy('min') as $tier) {
            if ($tier['min'] === $last['min']) {
                return 'Deux prix de gros commencent au même nombre ('.$tier['min'].').';
            }
            if ($tier['price'] >= $last['price']) {
                return 'À partir de '.$tier['min'].', le prix doit être plus bas que '.gnf($last['price']).'.';
            }
            $last = $tier;
        }

        return null;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('position');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function firstImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderBy('position');
    }

    /** Prix affiché sur la carte : le moins cher des variantes. */
    public function fromPrice(): int
    {
        return (int) $this->variants->min('price');
    }

    /** Stock total, ou null si le produit ne suit pas le stock. */
    public function totalStock(): ?int
    {
        return $this->track_stock ? (int) $this->variants->sum('stock') : null;
    }

    public function isSoldOut(): bool
    {
        return $this->track_stock && $this->totalStock() <= 0;
    }
}
