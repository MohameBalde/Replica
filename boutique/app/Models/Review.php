<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Avis d'un client, possible seulement après une commande livrée de la vitrine.
 * Le commerçant répond ou masque un commentaire, mais la note reste comptée :
 * la moyenne affichée est la vraie.
 */
class Review extends Model
{
    protected $fillable = ['rating', 'author', 'comment', 'reply', 'comment_hidden'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'comment_hidden' => 'boolean'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** « Aïcha Bah » signe « Aïcha B. » : le nom complet n'est jamais public. */
    public static function signature(string $name): string
    {
        $words = preg_split('/\s+/u', Str::squish($name), -1, PREG_SPLIT_NO_EMPTY);
        $first = Str::limit($words[0] ?? 'Client', 40, '');

        return count($words) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($words), 0, 1)).'.' : $first;
    }
}
