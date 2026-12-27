<?php

namespace App\Providers;

use Anthropic\Client;
use App\Support\AiSettings;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le délai se règle sur le client HTTP. Pas de nouvel essai automatique : un processus PHP
        // ne doit pas rester bloqué plus de 40 secondes, et le commerçant peut réappuyer.
        $this->app->bind(Client::class, fn () => new Client(
            apiKey: (string) AiSettings::key(),
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 40.0, 'connect_timeout' => 5.0]), 'maxRetries' => 0],
        ));
    }

    public function boot(): void
    {
        // Un compteur par usage : ajouter 10 articles au panier ne doit pas
        // empêcher d'envoyer sa capture de paiement ensuite.
        RateLimiter::for('cart', fn (Request $r) => Limit::perMinute(60)->by('cart|'.$r->ip()));
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(10)->by('checkout|'.$r->ip()));
        // Le limiteur passe avant la liaison des modèles : on s'appuie sur le chemin (/c/{jeton}/preuve).
        RateLimiter::for('proof', fn (Request $r) => Limit::perHour(10)->by('proof|'.$r->ip().'|'.$r->path()));
        RateLimiter::for('promo', fn (Request $r) => Limit::perMinute(10)->by('promo|'.$r->ip()));
        RateLimiter::for('review', fn (Request $r) => Limit::perMinute(6)->by('review|'.$r->ip()));
        RateLimiter::for('ai', fn (Request $r) => [Limit::perMinute(6)->by('ai|'.$r->user()?->id), Limit::perDay(60)->by('ai-jour|'.$r->user()?->id)]);
        RateLimiter::for('courier', fn (Request $r) => Limit::perMinute(10)->by('courier|'.$r->ip()));
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by('auth|'.$r->ip()));
        RateLimiter::for('push', fn (Request $r) => Limit::perMinute(10)->by('push|'.$r->user()?->id));
    }
}
