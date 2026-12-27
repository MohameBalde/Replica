<?php

namespace App\Services;

use App\Models\PromoCode;
use App\Models\Store;
use Illuminate\Http\Request;

/** Code promo choisi par le visiteur, gardé dans sa session pour une boutique. */
class Promo
{
    /** Lien partagé par le commerçant : ?promo=TABASKI applique le code tout seul. */
    public static function capture(Request $request, Store $store): void
    {
        if (is_string($request->query('promo')) && $code = self::find($store, $request->query('promo'))) {
            self::remember($store, $code);
        }
    }

    public static function find(Store $store, ?string $code): ?PromoCode
    {
        $code = PromoCode::normalize($code);

        return $code !== '' && mb_strlen($code) <= 20 && $store->canUsePromos()
            ? $store->promoCodes()->where('code', $code)->first()
            : null;
    }

    public static function remember(Store $store, PromoCode $code): void
    {
        session(['promo.'.$store->id => $code->code]);
    }

    public static function forget(Store $store): void
    {
        session()->forget('promo.'.$store->id);
    }

    /** Le code en cours, s'il peut encore servir (le minimum d'achat se vérifie avec le panier). */
    public static function current(Store $store): ?PromoCode
    {
        $code = self::find($store, session('promo.'.$store->id));

        return $code?->isUsable() ? $code : null;
    }

    /** @return array{code: PromoCode, discount: int, refusal: ?string}|null */
    public static function forCart(Store $store, int $subtotal): ?array
    {
        if (! $code = self::current($store)) {
            return null;
        }
        $refusal = $code->refusal($subtotal);

        return ['code' => $code, 'discount' => $refusal ? 0 : $code->discount($subtotal), 'refusal' => $refusal];
    }
}
