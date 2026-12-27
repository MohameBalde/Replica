<?php

namespace App\Support;

/**
 * Réglages de l'aide à l'écriture par IA. Tant qu'aucune clé n'est posée, la fonction
 * n'existe nulle part : ni bouton, ni promesse dans les formules.
 *
 * La clé est collée par le responsable du site avec « artisan wanllan:ia » et gardée dans
 * storage/app/private/ia.json (hors du dépôt, lisible par le site seulement).
 */
class AiSettings
{
    /** Modèles proposés : nom, prix en dollars par million de jetons (entrée, sortie). */
    public const MODELS = [
        'claude-opus-5-6' => ['label' => 'complet', 'input' => 4.0, 'output' => 20.0],
        'claude-haiku-5-5' => ['label' => 'economique', 'input' => 0.1, 'output' => 0.5],
    ];

    public const DEFAULT_MODEL = 'claude-opus-5-6';

    public static function path(): string
    {
        return config('wanllan.ai.file') ?: storage_path('app/private/ia.json');
    }

    /** @return array{key?: string, model?: string} */
    private static function saved(): array
    {
        $path = self::path();

        return is_file($path) ? (array) json_decode((string) @file_get_contents($path), true) : [];
    }

    public static function key(): ?string
    {
        return (config('wanllan.ai.key') ?: (self::saved()['key'] ?? null)) ?: null;
    }

    public static function model(): string
    {
        $model = config('wanllan.ai.model') ?: (self::saved()['model'] ?? null);

        return isset(self::MODELS[$model]) ? $model : self::DEFAULT_MODEL;
    }

    public static function enabled(): bool
    {
        return self::key() !== null;
    }

    /** Fiches par boutique et par mois. */
    public static function monthlyQuota(): int
    {
        return (int) config('wanllan.ai.monthly_quota');
    }

    /** @param  array{key?: string, model?: string}  $values */
    public static function save(array $values): void
    {
        $path = self::path();
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        // Fichier fermé aux autres comptes du serveur avant d'y écrire la clé.
        touch($path);
        chmod($path, 0600);
        file_put_contents($path, json_encode($values + self::saved()), LOCK_EX);
    }

    public static function forget(): void
    {
        @unlink(self::path());
    }

    /** Coût estimé en dollars, au tarif public de chaque modèle. */
    public static function cost(string $model, int $input, int $output): float
    {
        $price = self::MODELS[$model] ?? self::MODELS[self::DEFAULT_MODEL];

        return ($input * $price['input'] + $output * $price['output']) / 1_000_000;
    }
}
