<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** « 28/12 à 10:12 · Aïssatou : Paiement : Non payée → Payée ». */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'user_id', 'author', 'action'];

    /** Champs suivis : [nom affiché, libellés]. */
    public const FIELDS = [
        'status' => ['Commande', Order::STATUSES],
        'payment_status' => ['Paiement', Order::PAYMENT_STATUSES],
        'fulfillment_status' => ['Livraison', Order::FULFILLMENT_STATUSES],
    ];

    /** « Paiement : Non payée → Payée », ou vide si rien n'a changé. */
    public static function changes(array $before, array $after): string
    {
        return collect(self::FIELDS)->filter(fn ($f, $key) => $before[$key] !== $after[$key])
            ->map(fn ($f, $key) => $f[0].' : '.($f[1][$before[$key]] ?? $before[$key]).' → '.($f[1][$after[$key]] ?? $after[$key]))
            ->implode(' · ');
    }

    /** @param  int|iterable<int>  $orders  une commande ou plusieurs (actions en masse) */
    public static function record(int|iterable $orders, string $action): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }
        $rows = collect(is_int($orders) ? [$orders] : $orders)->map(fn ($id) => [
            'order_id' => $id, 'user_id' => $user->id, 'author' => mb_substr($user->name, 0, 120),
            'action' => mb_substr($action, 0, 255), 'created_at' => now(),
        ]);
        if ($rows->isNotEmpty()) {
            self::insert($rows->all());
        }
    }
}
