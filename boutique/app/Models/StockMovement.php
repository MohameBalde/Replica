<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = ['store_id', 'variant_id', 'order_id', 'delta', 'reason', 'author'];

    public const REASONS = ['sale' => 'Vendu', 'cancel' => 'Commande annulée', 'restock' => 'Stock de départ', 'adjust' => 'Corrigé'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Les derniers changements de stock d'un produit, le plus récent d'abord. */
    public static function latestFor(Product $product, int $limit = 15): Collection
    {
        return self::whereIn('variant_id', $product->variants->modelKeys())->with('variant:id,name', 'order:id,number')->latest('id')->limit($limit)->get();
    }
}
