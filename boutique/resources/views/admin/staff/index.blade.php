<x-layouts.admin title="Réglages">
    @include('admin.settings._tabs')

    @if ($link = session('staff_link'))
        <section class="section">
            <h2 class="section-title">Envoyez le lien à {{ $link['name'] }}</h2>
            <p class="text-sm text-text-muted">WhatsApp s'ouvre avec le message prêt. Envoyez-le seulement à cette personne : le lien sert une seule fois.</p>
            <a href="{{ $link['url'] }}" class="btn btn-whatsapp btn-lg mt-3" target="_blank" rel="noopener"><x-icon name="message" :size="20" /> Envoyer sur WhatsApp</a>
        </section>
    @endif

    @if (! $allowed)
        <section class="section">
            <h2 class="section-title">Employés</h2>
            <p>Votre vendeur gère les commandes avec son propre numéro et son propre mot de passe. Vous gardez le vôtre, et vous voyez qui a fait quoi.</p>
            <p class="mt-3 rounded-md bg-accent-soft p-3 text-sm text-accent-strong">Compris dans la formule {{ $plan['name'] }}, {{ gnf($plan['monthly']) }} par mois, sans prélèvement : jusqu'à {{ $max }} employés.</p>
            <a href="{{ route('admin.subscription') }}" class="btn btn-primary mt-3">Voir les formules</a>
        </section>
    @endif

    @if ($members->isNotEmpty())
        <section class="section">
            <h2 class="section-title">Vos employés <span class="font-normal text-text-muted">({{ $members->count() }} sur {{ $max }})</span></h2>
            @unless ($allowed)<p class="mb-3 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">Leur accès est en pause : votre formule Pro est terminée. Il revient avec la formule.</p>@endunless
            <ul class="divide-y divide-border">
                @foreach ($members as $member)
                    <li class="py-4 first:pt-0 last:pb-0">
                        <p class="flex flex-wrap items-center gap-x-2">
                            <span class="font-semibold [overflow-wrap:anywhere]">{{ $member->name }}</span>
                            <span class="badge ml-auto {{ ! $member->hasJoined() ? 'badge-warning' : ($allowed ? 'badge-success' : 'badge-neutral') }}">{{ ! $member->hasJoined() ? 'Invitation envoyée' : ($allowed ? 'Actif' : 'En pause') }}</span>
                        </p>
                        <p class="text-sm text-text-muted">{{ phone_display($member->phone) }} · {{ $member->hasJoined() ? 'depuis le '.$member->joined_at->timezone('Africa/Conakry')->format('d/m/Y') : ($member->invite_expires_at?->isFuture() ? 'lien valable jusqu\'au '.$member->invite_expires_at->timezone('Africa/Conakry')->format('d/m') : 'lien expiré') }}</p>
                        <p class="mt-1 text-sm">{{ $member->can_edit_products ? 'Commandes, stock, produits et prix' : 'Commandes et stock' }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-x-5">
                            <form method="POST" action="{{ route('admin.staff.update', $member->id) }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="can_edit_products" value="{{ $member->can_edit_products ? 0 : 1 }}">
                                <button class="min-h-tap text-sm font-semibold text-accent" type="submit">{{ $member->can_edit_products ? 'Retirer les produits et les prix' : 'Autoriser les produits et les prix' }}</button>
                            </form>
                            @if ($allowed && (! $member->hasJoined() || $member->passwordCanBeReset()))
                                <form method="POST" action="{{ route('admin.staff.link', $member->id) }}">@csrf<button class="min-h-tap text-sm font-semibold text-accent" type="submit">{{ $member->hasJoined() ? 'Mot de passe oublié' : 'Nouveau lien' }}</button></form>
                            @endif
                            <form method="POST" action="{{ route('admin.staff.destroy', $member->id) }}" onsubmit="return confirm(@js('Retirer l\'accès de '.$member->name.' ? C\'est immédiat, sur tous ses appareils.'))">@csrf @method('DELETE')<button class="min-h-tap text-sm text-text-muted underline" type="submit">Retirer l'accès</button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($allowed && $members->count() < $max)
        <section class="section">
            <h2 class="section-title">Inviter un employé</h2>
            <form method="POST" action="{{ route('admin.staff.store') }}" novalidate>
                @csrf
                <div class="field">
                    <label class="label" for="name">Son nom</label>
                    <input class="input @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" maxlength="120" autocomplete="off" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label class="label" for="phone">Son numéro WhatsApp</label>
                    <div class="input-group @error('phone') is-invalid @enderror">
                        <span class="input-addon">+224</span>
                        <input class="input" id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') ? substr(old('phone'), -9) : '' }}" placeholder="620 00 00 00" autocomplete="off" required aria-describedby="phone-help @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                    </div>
                    <p class="help" id="phone-help">Il lui servira à se connecter.</p>
                    @error('phone')<p class="error" id="phone-error">{{ $message }}</p>@enderror
                </div>
                <label class="card mb-4 flex items-center gap-3 p-4">
                    <span class="flex-1">
                        <span class="block font-semibold">Peut modifier les produits et les prix</span>
                        <span class="text-sm text-text-muted">Sinon, il change seulement le stock et vend au prix du catalogue.</span>
                    </span>
                    <span class="switch"><input type="checkbox" role="switch" name="can_edit_products" value="1" @checked(old('can_edit_products'))><span></span></span>
                </label>
                <button class="btn btn-primary btn-lg" type="submit">Préparer l'invitation</button>
            </form>
        </section>
    @endif

    <section class="section border-b-0">
        <h2 class="section-title">Ce que voit un employé</h2>
        <ul class="space-y-1 text-sm">
            @foreach (['Les commandes : confirmer, encaisser, livrer, annuler', 'Le numéro et l\'adresse du client de chaque commande', 'Le stock, et les liens à partager'] as $yes)
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 shrink-0 text-success" /> {{ $yes }}</li>
            @endforeach
            @foreach (['Vos chiffres de vente et l\'export', 'La liste des clients et les avis', 'Vos réglages, vos numéros de paiement et votre abonnement'] as $no)
                <li class="flex gap-2 text-text-muted"><x-icon name="lock" :size="16" class="mt-0.5 shrink-0" /> <span><span class="sr-only">Caché : </span>{{ $no }}</span></li>
            @endforeach
        </ul>
        <p class="help">En bas de chaque commande, « Historique » montre qui a fait quoi, même après le départ d'un employé.</p>
    </section>
</x-layouts.admin>
