<?php

namespace App\Models;

use App\Support\Period;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Code promo d'une boutique. La remise porte sur les articles, jamais sur la livraison. */
class PromoCode extends Model
{
    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    protected $fillable = ['code', 'type', 'value', 'min_order', 'max_uses', 'once_per_customer', 'expires_on', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'min_order' => 'integer', 'max_uses' => 'integer', 'uses' => 'integer',
            'once_per_customer' => 'boolean', 'is_active' => 'boolean', 'expires_on' => 'date:Y-m-d'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** « tabaski 10 » et « TABASKI10 » sont le même code. */
    public static function normalize(?string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $code));
    }

    public function label(): string
    {
        return '−'.($this->type === self::PERCENT ? $this->value.' %' : gnf($this->value));
    }

    public function discount(int $subtotal): int
    {
        return $this->type === self::PERCENT ? intdiv($subtotal * $this->value, 100) : min($this->value, $subtotal);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->format('Y-m-d') < Period::today();
    }

    public function isUsedUp(): bool
    {
        return $this->max_uses !== null && $this->uses >= $this->max_uses;
    }

    public function isUsable(): bool
    {
        return $this->is_active && ! $this->isExpired() && ! $this->isUsedUp();
    }

    /** Pourquoi le code ne s'applique pas à ce panier (null s'il s'applique). Montré au client. */
    public function refusal(int $subtotal, ?string $phone = null): ?string
    {
        return match (true) {
            ! $this->is_active => 'Le code '.$this->code.' n\'est plus valable.',
            $this->isExpired() => 'Le code '.$this->code.' a expiré.',
            $this->isUsedUp() => 'Le code '.$this->code.' a déjà été utilisé le nombre de fois prévu.',
            $subtotal < $this->min_order => 'Le code '.$this->code.' marche à partir de '.gnf($this->min_order).' d\'articles.',
            $phone !== null && $this->once_per_customer && $this->usedBy($phone) => 'Vous avez déjà utilisé le code '.$this->code.'.',
            default => null,
        };
    }

    private function usedBy(string $phone): bool
    {
        return Order::where('store_id', $this->store_id)->where('customer_phone', $phone)
            ->where('promo_code', $this->code)->where('status', '!=', 'cancelled')->exists();
    }

    /** Message à envoyer aux clients, avec le lien qui applique le code tout seul. */
    public function shareText(Store $store): string
    {
        return '🎁 '.$this->label().' chez '.$store->name.' avec le code '.$this->code
            .($this->min_order ? ', dès '.gnf($this->min_order).' d\'achat' : '')
            .($this->expires_on ? ', jusqu\'au '.$this->expires_on->format('d/m') : '').'.'
            ."\n".'Commandez ici, la remise est déjà dedans : '.$this->shareUrl($store);
    }

    public function shareUrl(Store $store): string
    {
        return route('shop.show', $store).'?promo='.rawurlencode($this->code).'&src=whatsapp';
    }
}
