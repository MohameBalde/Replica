<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Un employé : il se connecte avec son propre numéro et son propre mot de passe,
 * et ne voit que les pages listées ici. Une nouvelle page est donc fermée par défaut.
 */
class StoreMember extends Model
{
    /** Pages et actions ouvertes à tous les employés (noms de routes, sans « admin. »). */
    public const ROUTES = [
        'home', 'push.store', 'push.destroy', 'push.test', 'me', 'me.leave',
        'orders.index', 'orders.bulk', 'orders.create', 'orders.store', 'orders.show', 'orders.print',
        'orders.statuses', 'orders.schedule', 'orders.remind', 'orders.courier', 'orders.cancel', 'orders.proof',
        'products.index', 'products.stock', 'products.stock.update',
        'share', 'share.qr', 'share.image',
    ];

    /** En plus, si le patron l'autorise : produits, prix et catégories. */
    public const PRODUCT_ROUTES = [
        'products.create', 'products.store', 'products.edit', 'products.update', 'products.ai',
        'products.import', 'products.import.read', 'products.import.preview', 'products.import.apply', 'products.template', 'products.export',
        'categories.index', 'categories.store', 'categories.update', 'categories.move', 'categories.destroy',
    ];

    public const INVITE_DAYS = 7;

    protected $fillable = ['name', 'phone', 'can_edit_products'];

    protected function casts(): array
    {
        return ['can_edit_products' => 'boolean', 'created_account' => 'boolean', 'invite_expires_at' => 'datetime', 'joined_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allows(?string $route): bool
    {
        $name = Str::after((string) $route, 'admin.');

        return in_array($name, self::ROUTES, true) || ($this->can_edit_products && in_array($name, self::PRODUCT_ROUTES, true));
    }

    public function hasJoined(): bool
    {
        return $this->user_id !== null;
    }

    /** Lien d'invitation : 7 jours, une seule fois. Un nouveau lien annule le précédent. */
    public function createInviteUrl(): string
    {
        $token = Str::random(48);
        $this->forceFill(['invite_hash' => hash('sha256', $token), 'invite_expires_at' => now()->addDays(self::INVITE_DAYS)])->save();

        return route('staff.join', $token);
    }

    public static function findByInvite(string $token): ?self
    {
        return self::where('invite_hash', hash('sha256', $token))->whereNull('user_id')
            ->where('invite_expires_at', '>', now())->with('store')->first();
    }

    /** Le patron ne peut refaire que le mot de passe d'un compte né de son invitation, jamais celui d'un compte plus ancien. */
    public function passwordCanBeReset(): bool
    {
        return $this->hasJoined() && $this->created_account && ! $this->user->is_team;
    }

    /** Fin de l'accès, tout de suite et sur tous les appareils. L'historique des commandes garde le nom. */
    public function remove(): void
    {
        DB::transaction(function () {
            $user = $this->user;
            $this->delete();
            if (! $user) {
                return;
            }
            $user->pushSubscriptions()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            if ($this->created_account && ! $user->is_team && ! $user->store()->exists()) {
                $user->delete();
            } else {
                $user->forceFill(['remember_token' => Str::random(60)])->save();
            }
        });
    }
}
