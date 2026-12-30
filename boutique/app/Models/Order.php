<?php

namespace App\Models;

use App\Support\DeliverySlots;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUSES = [
        'pending' => 'En attente',
        'confirmed' => 'Confirmée',
        'completed' => 'Terminée',
        'cancelled' => 'Annulée',
    ];

    public const PAYMENT_STATUSES = [
        'unpaid' => 'Non payée',
        'confirming' => 'Paiement à vérifier',
        'partially_paid' => 'Partiellement payée',
        'paid' => 'Payée',
        'refunded' => 'Remboursée',
    ];

    public const FULFILLMENT_STATUSES = [
        'unfulfilled' => 'Non préparée',
        'ready' => 'Prête',
        'out_for_delivery' => 'En livraison',
        'fulfilled' => 'Livrée',
    ];

    /** Origines d'une commande. Toutes sont acceptées dans ?src= sauf « manual » ; une autre valeur devient « direct ». */
    public const SOURCES = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'whatsapp' => 'WhatsApp',
        'messenger' => 'Messenger',
        'qr' => 'QR code',
        'direct' => 'Direct',
        'manual' => 'Saisie à la main',
    ];

    /** Ce que le livreur peut signaler depuis sa fiche course. */
    public const COURIER_ISSUES = [
        'unreachable' => 'Client injoignable',
        'absent' => 'Client absent',
        'address' => 'Adresse introuvable',
        'refused' => 'Colis refusé par le client',
    ];

    /** Le lien du livreur cesse de marcher après ce délai (il montre le nom, le numéro et l'adresse du client). */
    public const COURIER_DAYS = 7;

    /** Commande saisie par le commerçant (pas une source de ?src=). */
    public const MANUAL = 'manual';

    /**
     * Ce qui compte dans les chiffres de ventes (Accueil, Partager) : les commandes
     * ni annulées ni remboursées, payées ou non. Montant compté : total, livraison comprise.
     */
    public const COUNTED_STATUSES = ['pending', 'confirmed', 'completed'];

    public const COUNTED_PAYMENTS = ['unpaid', 'confirming', 'partially_paid', 'paid'];

    protected $fillable = [
        'customer_id', 'number', 'public_token', 'status', 'payment_status', 'fulfillment_status',
        'customer_name', 'customer_phone', 'address', 'note', 'answers', 'delivery_method_id', 'delivery_method_name',
        'delivery_fee', 'deliver_on', 'deliver_from', 'deliver_to', 'discount', 'promo_code', 'payment_method_id', 'payment_method_type', 'subtotal', 'total', 'currency',
        'source', 'campaign', 'internal_note', 'whatsapp_sent_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'subtotal' => 'integer',
            'delivery_fee' => 'integer',
            'discount' => 'integer',
            'total' => 'integer',
            'answers' => 'array',
            'whatsapp_sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
            'courier_link_at' => 'datetime',
            'delivered_at' => 'datetime',
            'courier_issue_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_token';
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->latest('id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function isDelivered(): bool
    {
        return ! $this->isCancelled() && ($this->status === 'completed' || $this->fulfillment_status === 'fulfilled');
    }

    /** Un avis demande une commande livrée, passée par un client sur la vitrine ; le commerçant et ses employés connectés ne notent pas la boutique. */
    public function canBeReviewed(): bool
    {
        return $this->isDelivered() && $this->source !== self::MANUAL
            && ! $this->store->isRunBy(auth()->user());
    }

    public function paymentProofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class)->latest();
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function scopeCounted(Builder $query): void
    {
        $query->whereIn('status', self::COUNTED_STATUSES)->whereIn('payment_status', self::COUNTED_PAYMENTS);
    }

    /** Commande enregistrée, mais jamais envoyée sur WhatsApp par le client, et pas encore relancée. */
    public function scopeToRemind(Builder $query): void
    {
        $query->where('status', 'pending')->whereNull('whatsapp_sent_at')->whereNull('reminded_at');
    }

    /**
     * Rendez-vous de livraison ou de retrait qui reste à tenir. « deliver_on » est un texte
     * « 2026-12-31 » : pas de conversion, donc la même comparaison sur MySQL et SQLite.
     */
    public function scopeScheduled(Builder $query): void
    {
        $query->whereNotNull('deliver_on')->whereIn('status', ['pending', 'confirmed'])->where('fulfillment_status', '!=', 'fulfilled');
    }

    /** À livrer aujourd'hui, retards compris. */
    public function scopeDueToday(Builder $query): void
    {
        $query->scheduled()->where('deliver_on', '<=', Period::today());
    }

    public function scopeDueLater(Builder $query): void
    {
        $query->scheduled()->where('deliver_on', '>', Period::today());
    }

    /** « jeudi 31 décembre, 9 h – 12 h », ou null sans rendez-vous. */
    public function deliveryTime(): ?string
    {
        return $this->deliver_on ? DeliverySlots::long($this->deliver_on, $this->deliver_from, $this->deliver_to) : null;
    }

    /** « Demain 9 h – 12 h », pour les listes du commerçant. */
    public function deliveryTimeShort(): ?string
    {
        return $this->deliver_on ? DeliverySlots::short($this->deliver_on, $this->deliver_from, $this->deliver_to) : null;
    }

    /** Un rendez-vous peut encore être fixé ou changé. */
    public function canBeScheduled(): bool
    {
        return ! $this->isCancelled() && ! $this->isDelivered();
    }

    public function isLate(): bool
    {
        return $this->deliver_on && $this->canBeScheduled()
            && CarbonImmutable::now(Period::TZ)->format('Y-m-d H:i') > $this->deliver_on.' '.($this->deliver_to ?? '24:00');
    }

    /** Le client a une adresse, et la commande n'est ni annulée ni livrée : on peut la confier à un livreur. */
    public function canBeDelivered(): bool
    {
        return filled($this->address) && ! $this->isCancelled() && $this->status !== 'completed' && $this->fulfillment_status !== 'fulfilled';
    }

    /** Le lien du livreur montre encore les informations du client. */
    public function courierLinkIsValid(): bool
    {
        return $this->canBeDelivered() && $this->courier_link_at?->gt(now()->subDays(self::COURIER_DAYS));
    }

    /**
     * Argent que le livreur doit encaisser : un montant, 0 si tout est payé, ou null
     * quand seule la boutique peut le dire (avance déjà versée, paiement à vérifier…).
     */
    public function amountToCollect(): ?int
    {
        return match (true) {
            $this->payment_status === 'paid' => 0,
            $this->isCashOnDelivery() && $this->payment_status === 'unpaid' => $this->total,
            default => null,
        };
    }

    /** Position partagée par le client (lien Google Maps dans l'adresse, une réponse ou la note). */
    public function mapUrl(): ?string
    {
        $text = implode(' ', [$this->address, ...array_column($this->answers ?? [], 'a'), $this->note]);

        return preg_match('~https://(?:maps\.app\.goo\.gl|goo\.gl/maps|maps\.google\.com|(?:www\.)?google\.com/maps)[/?][^\s<>"\']+~i', $text, $m) ? $m[0] : null;
    }

    public function isCashOnDelivery(): bool
    {
        return $this->payment_method_type === PaymentMethod::CASH_ON_DELIVERY;
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** « via TikTok », « saisie à la main », ou rien pour une visite directe. */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            'direct' => '',
            self::MANUAL => 'saisie à la main',
            default => 'via '.(self::SOURCES[$this->source] ?? $this->source),
        };
    }

    public function paymentLabel(): string
    {
        return PaymentMethod::LABELS[$this->payment_method_type] ?? $this->payment_method_type;
    }
}
