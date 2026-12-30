<x-layouts.guest title="Rejoindre une boutique">
    @if (! $member)
        <h1 class="text-display font-bold">Ce lien ne marche plus</h1>
        <p class="mt-3 text-text-muted">Il a déjà servi, ou il est trop ancien. Demandez un nouveau lien au patron de la boutique.</p>
        <a href="{{ route('login') }}" class="btn btn-primary btn-lg mt-8">Se connecter</a>
    @elseif ($otherAccount)
        <h1 class="text-display font-bold">Ce lien est pour {{ $member->name }}</h1>
        <p class="mt-3 text-text-muted">Vous êtes connecté avec un autre compte. Envoyez ce lien à {{ $member->name }}, au {{ phone_display($member->phone) }}. Si c'est vous, déconnectez-vous puis ouvrez-le à nouveau.</p>
        <a href="{{ route('admin.home') }}" class="btn btn-primary btn-lg mt-8">Retour à mon espace</a>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<button class="btn btn-ghost w-full" type="submit">Me déconnecter</button></form>
    @elseif ($blocked)
        <h1 class="text-display font-bold">Impossible avec ce numéro</h1>
        <p class="mt-3 text-text-muted">{{ $blocked }}</p>
        <a href="{{ route('login') }}" class="btn btn-primary btn-lg mt-8">Se connecter</a>
    @else
        <h1 class="text-display font-bold">Travaillez avec {{ $member->store->name }}</h1>
        <p class="mt-3 text-text-muted">
            @if ($user) Le {{ phone_display($member->phone) }} a déjà un compte Wanllan. Entrez son mot de passe pour rejoindre la boutique.
            @else Vous allez gérer les commandes et le stock. Choisissez votre mot de passe et gardez-le pour vous : même votre patron ne le voit pas. @endif
        </p>
        <form method="POST" action="{{ route('staff.accept', $token) }}" class="mt-8" novalidate>
            @csrf
            <div class="field">
                <label class="label" for="username">Votre numéro</label>
                <input class="input bg-surface" id="username" name="username" value="{{ phone_display($member->phone) }}" autocomplete="username" readonly>
                @unless ($user)<p class="help">Il vous servira à vous connecter.</p>@endunless
            </div>
            @unless ($user)
                <div class="field">
                    <label class="label" for="name">Votre nom</label>
                    <input class="input @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $member->name) }}" autocomplete="name" maxlength="120" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                </div>
            @endunless
            <div class="field">
                <label class="label" for="password">Mot de passe</label>
                <input class="input @error('password') is-invalid @enderror" id="password" name="password" type="password" autocomplete="{{ $user ? 'current-password' : 'new-password' }}" required
                       @unless ($user) aria-describedby="password-help @error('password') password-error @enderror" @endunless @error('password') aria-invalid="true" @enderror>
                @unless ($user)<p class="help" id="password-help">Au moins 8 caractères.</p>@endunless
                @error('password')<p class="error" id="password-error">{{ $message }}</p>@enderror
            </div>
            @unless ($user)
                <div class="field">
                    <label class="label" for="password_confirmation">Confirmez le mot de passe</label>
                    <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
            @endunless
            <button class="btn btn-primary btn-lg mt-2" type="submit">Rejoindre la boutique</button>
            <p class="help text-center">En continuant, vous acceptez les <a class="font-semibold text-accent" href="{{ route('legal.terms') }}">conditions d'utilisation</a> et la <a class="font-semibold text-accent" href="{{ route('legal.privacy') }}">politique de confidentialité</a>.</p>
        </form>
    @endif
</x-layouts.guest>
