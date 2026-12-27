<x-layouts.admin title="Réglages">
    @include('admin.settings._tabs')

    @if (! $allowed)
        <section class="section">
            <h2 class="section-title">Codes promo</h2>
            <p>Offrez une remise à vos clients (« TABASKI10 : −10 % »), limitez-la dans le temps et voyez combien elle rapporte.</p>
            <p class="mt-3 rounded-md bg-accent-soft p-3 text-sm text-accent-strong">Compris dans la formule {{ $plan['name'] }}, {{ gnf($plan['monthly']) }} par mois, sans prélèvement.</p>
            <a href="{{ route('admin.subscription') }}" class="btn btn-primary mt-3">Voir les formules</a>
            @if ($codes->isNotEmpty())<p class="help">Vos {{ $codes->count() }} codes sont en pause. Ils reviennent avec la formule.</p>@endif
        </section>
    @else
        @if ($codes->isNotEmpty())
            <section class="section">
                <h2 class="section-title">Vos codes</h2>
                <ul class="divide-y divide-border">
                    @foreach ($codes as $code)
                        @php $state = ! $code->is_active ? ['Arrêté', 'badge-neutral'] : ($code->isExpired() ? ['Expiré', 'badge-neutral'] : ($code->isUsedUp() ? ['Épuisé', 'badge-neutral'] : ['En cours', 'badge-success'])); @endphp
                        <li class="py-3 first:pt-0">
                            <p class="flex flex-wrap items-center gap-x-2"><span class="font-mono text-lg font-bold">{{ $code->code }}</span> <span class="font-semibold">{{ $code->label() }}</span> <span class="badge {{ $state[1] }} ml-auto">{{ $state[0] }}</span></p>
                            <p class="text-sm text-text-muted">
                                {{ collect([
                                    $code->min_order ? 'dès '.gnf($code->min_order) : null,
                                    $code->expires_on ? 'jusqu\'au '.$code->expires_on->format('d/m/Y') : 'sans date de fin',
                                    $code->once_per_customer ? 'une fois par client' : null,
                                ])->filter()->implode(' · ') }}
                            </p>
                            <p class="text-sm">Utilisé {{ $code->uses }} fois{{ $code->max_uses ? ' sur '.$code->max_uses : '' }}@if ($sales[$code->code] ?? 0) · <strong>{{ gnf((int) $sales[$code->code]) }}</strong> de commandes @endif</p>
                            <div class="mt-2 flex flex-wrap items-center gap-x-5">
                                @if ($code->isUsable())
                                    <a href="{{ \App\Services\WhatsAppMessage::share($code->shareText($store)) }}" class="btn btn-whatsapp w-auto px-4" target="_blank" rel="noopener"><x-icon name="share" :size="18" /> Partager</a>
                                @endif
                                @if (! $code->isExpired() && ! $code->isUsedUp())
                                    <form method="POST" action="{{ route('admin.promos.toggle', $code->id) }}">@csrf<button class="min-h-tap text-sm font-semibold text-accent" type="submit">{{ $code->is_active ? 'Arrêter' : 'Remettre en marche' }}</button></form>
                                @endif
                                @if (! $code->uses)
                                    <form method="POST" action="{{ route('admin.promos.destroy', $code->id) }}" onsubmit="return confirm('Supprimer le code {{ $code->code }} ?')">@csrf @method('DELETE')<button class="min-h-tap text-sm text-text-muted underline" type="submit">Supprimer</button></form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <form method="POST" action="{{ route('admin.promos.store') }}" class="section" novalidate>
            @csrf
            <h2 class="section-title">Créer un code</h2>
            <div class="field">
                <label class="label" for="code">Le code</label>
                <input class="input uppercase @error('code') is-invalid @enderror" id="code" name="code" value="{{ old('code') }}" maxlength="20" placeholder="TABASKI10" autocomplete="off" autocapitalize="characters" spellcheck="false">
                @error('code')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="field">
                    <label class="label" for="value">La remise</label>
                    <input class="input @error('value') is-invalid @enderror" id="value" name="value" value="{{ old('value') }}" inputmode="numeric" placeholder="10">
                </div>
                <div class="field">
                    <label class="label" for="type">En</label>
                    <select class="input" id="type" name="type">
                        <option value="percent" @selected(old('type') !== 'amount')>% du prix</option>
                        <option value="amount" @selected(old('type') === 'amount')>GNF</option>
                    </select>
                </div>
            </div>
            @error('value')<p class="error -mt-2 mb-3">{{ $message }}</p>@enderror
            <div class="field">
                <label class="label" for="min_order">Minimum d'achat <span class="font-normal text-text-muted">(facultatif avec un %)</span></label>
                <div class="input-group @error('min_order') is-invalid @enderror"><input class="input" id="min_order" name="min_order" value="{{ old('min_order') }}" inputmode="numeric" placeholder="200 000"><span class="input-addon">GNF</span></div>
                @error('min_order')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="field">
                    <label class="label" for="expires_on">Dernier jour</label>
                    <input class="input @error('expires_on') is-invalid @enderror" id="expires_on" name="expires_on" type="date" min="{{ \App\Support\Period::today() }}" value="{{ old('expires_on') }}">
                </div>
                <div class="field">
                    <label class="label" for="max_uses">Commandes max.</label>
                    <input class="input @error('max_uses') is-invalid @enderror" id="max_uses" name="max_uses" value="{{ old('max_uses') }}" inputmode="numeric" placeholder="50">
                </div>
            </div>
            @error('expires_on')<p class="error -mt-2 mb-3">{{ $message }}</p>@enderror
            @error('max_uses')<p class="error -mt-2 mb-3">{{ $message }}</p>@enderror
            <p class="help mt-0 mb-3">Vides = sans limite.</p>
            <label class="flex min-h-tap items-center gap-3">
                <input type="checkbox" name="once_per_customer" value="1" class="size-5 accent-accent" @checked(session()->hasOldInput() ? old('once_per_customer') : true)> Une seule fois par client
            </label>
            <button class="btn btn-primary mt-3" type="submit">Créer le code</button>
            <p class="help">La remise porte sur les articles, pas sur la livraison.</p>
        </form>
    @endif
</x-layouts.admin>
