<?php

namespace App\Console\Commands;

use App\Exceptions\AiUnavailable;
use App\Models\AiUsage;
use App\Models\ProductImage;
use App\Services\ImageProcessor;
use App\Services\ProductWriter;
use App\Support\AiSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ouvre, essaie, règle ou coupe l'aide à l'écriture par IA (formule Pro).
 *
 *   php artisan wanllan:ia                          demande la clé (jamais affichée), puis fait un essai
 *   php artisan wanllan:ia --modele=economique      change de modèle, puis fait un essai
 *   php artisan wanllan:ia --comparer               écrit la même fiche avec les deux modèles
 *   php artisan wanllan:ia --couper                 efface la clé : la fonction disparaît du site
 */
class SetupAi extends Command
{
    protected $signature = 'wanllan:ia
        {--modele= : complet ou economique}
        {--comparer : la même photo avec les deux modèles}
        {--nouvelle-cle : remplacer la clé}
        {--couper : effacer la clé et fermer la fonction}';

    protected $description = 'Ouvre, essaie, règle ou coupe l\'aide à l\'écriture par IA';

    public function handle(ProductWriter $writer, ImageProcessor $images): int
    {
        if ($this->option('couper')) {
            AiSettings::forget();
            $this->info('Clé effacée : l\'aide à l\'écriture n\'apparaît plus sur le site.');

            return self::SUCCESS;
        }

        if ($label = $this->option('modele')) {
            $model = collect(AiSettings::MODELS)->search(fn ($m) => $m['label'] === $label);
            if (! $model) {
                $this->error('Modèle inconnu. Choix : complet ou economique.');

                return self::FAILURE;
            }
            AiSettings::save(['model' => $model]);
        }

        $previous = AiSettings::key();
        $asked = ! $previous || $this->option('nouvelle-cle');
        if ($asked) {
            $key = trim((string) $this->secret('Collez la clé API Anthropic (elle ne s\'affiche pas)'));
            if (! str_starts_with($key, 'sk-ant-') || str_starts_with($key, 'sk-ant-admin')) {
                $this->error('Ce n\'est pas une clé API : elle commence par « sk-ant-api ». Rien n\'a changé.');

                return self::FAILURE;
            }
            AiSettings::save(['key' => $key]);
        }

        $failed = false;
        foreach ($this->option('comparer') ? array_keys(AiSettings::MODELS) : [AiSettings::model()] as $model) {
            $failed = ! $this->try($writer, $images, $model) || $failed;
        }
        if ($failed && $asked) {
            // Une clé qui ne marche pas ne doit pas afficher le bouton aux commerçants.
            $previous ? AiSettings::save(['key' => $previous]) : AiSettings::forget();
            $this->error('La clé n\'a pas marché : elle n\'est pas gardée. Vérifiez le crédit du compte et la clé, puis relancez.');
        }

        $this->report();

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function try(ProductWriter $writer, ImageProcessor $images, string $model): bool
    {
        $photo = ProductImage::latest('id')->limit(20)->get()->first(fn ($i) => Storage::disk('public')->exists($i->path));
        if (! $photo) {
            $this->warn('Aucune photo de produit sur le site : ajoutez un produit, puis relancez pour faire l\'essai.');

            return false;
        }

        $this->line('');
        $this->info('Essai du modèle « '.AiSettings::MODELS[$model]['label'].' » sur la photo de « '.$photo->product->name.' »…');
        $start = microtime(true);
        try {
            $text = $writer->write(null, [$images->jpeg((string) Storage::disk('public')->get($photo->path))], '', $model);
        } catch (AiUnavailable $e) {
            $cause = $e->getPrevious();
            $this->error($e->getMessage().($cause ? ' ['.Str::limit($cause::class.' '.($cause->status ?? ''), 120).']' : ''));

            return false;
        }

        $usage = AiUsage::latest('id')->first();
        $this->line('Nom         : '.$text['name']);
        $this->line('Catégorie   : '.$text['category']);
        $this->line('Description : '.$text['description']);
        $this->line('Statut      : '.$text['status']);
        $this->line('À compléter : '.implode(', ', $text['missing']));
        $this->line(sprintf('Durée %.1f s, environ %s $ pour cette fiche.', microtime(true) - $start,
            number_format(AiSettings::cost($model, $usage->input_tokens, $usage->output_tokens), 5, ',')));

        return true;
    }

    private function report(): void
    {
        $month = AiUsage::where('created_at', '>=', now()->startOfMonth())->get();
        $this->line('');
        $this->line('Modèle : '.AiSettings::MODELS[AiSettings::model()]['label'].'. Fonction '.(AiSettings::enabled() ? 'ouverte' : 'fermée').' (formule Pro, '.AiSettings::monthlyQuota().' fiches par boutique et par mois).');
        $this->line('Ce mois-ci : '.$month->count().' demande(s), environ '.number_format($month->sum(fn ($u) => AiSettings::cost($u->model, $u->input_tokens, $u->output_tokens)), 2, ',').' $.');
    }
}
