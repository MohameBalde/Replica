<x-layouts.shop :store="$store" :title="$product->name.' · '.$store->name"
    :description="collect([($product->variants->count() > 1 ? 'À partir de ' : '').gnf($product->fromPrice()), \Illuminate\Support\Str::limit($product->description, 150)])->filter()->implode(' · ')"
    :image="preview_url($product->images->first()?->path)" wide>
    <header class="flex h-14 items-center gap-2 px-2 lg:h-16 lg:px-6">
        <a href="{{ route('shop.show', $store) }}" class="inline-flex min-h-tap min-w-tap items-center justify-center" aria-label="Retour à la boutique"><x-icon name="back" /></a>
        <span class="truncate font-semibold">{{ $store->name }}</span>
    </header>

    <x-flash />

    @php
        $soldOut = $product->isSoldOut();
        $available = $product->variants->first(fn ($v) => $v->isAvailable()) ?? $product->variants->first();
        // Après une erreur (stock, texte manquant) : le choix du client s'il est encore en vente. Prix, maximum et badge le suivent.
        $selected = $product->variants->first(fn ($v) => $v->id === (int) old('variant_id') && $v->isAvailable()) ?? $available;
        $multi = $product->variants->count() > 1;
        $addons = $product->addonList();
        $bulk = $product->bulkList();
    @endphp

    {{-- Ordinateur : photos à gauche, choix et bouton à droite. --}}
    <div class="flex flex-1 flex-col lg:grid lg:grid-cols-2 lg:items-start lg:gap-10 lg:px-8 lg:pt-2 lg:pb-10">
    {{-- Photos : défilement horizontal natif (pas de carrousel JS). --}}
    <div class="relative bg-surface lg:overflow-hidden lg:rounded-lg {{ $soldOut ? 'opacity-50 grayscale' : '' }}">
        @if ($product->images->isNotEmpty())
            <ul class="flex snap-x snap-mandatory overflow-x-auto" aria-label="Photos">
                @foreach ($product->images as $image)
                    <li class="w-full shrink-0 snap-center">
                        <img src="{{ asset('storage/'.$image->path) }}" alt="{{ $product->name }}, photo {{ $loop->iteration }}"
                             class="aspect-square w-full object-cover" @unless ($loop->first) loading="lazy" @endunless>
                    </li>
                @endforeach
            </ul>
            @if ($product->images->count() > 1)
                <span class="badge badge-neutral absolute right-3 bottom-3">{{ $product->images->count() }} photos · glissez</span>
            @endif
        @else
            <div class="grid aspect-square place-items-center text-5xl font-bold text-text-muted" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 2)) }}</div>
        @endif
    </div>

    <form method="POST" action="{{ route('shop.cart.add', $store) }}" class="flex flex-1 flex-col" id="add-form">
        @csrf
        <div class="p-4 lg:p-0">
            <h1 class="text-xl font-bold lg:text-display">{{ $product->name }}</h1>
            <p class="price mt-1 text-lg" id="price">{{ gnf($product->unitPrice($selected, $inCart + 1)) }}</p>

            @if ($bulk)
                {{-- Prix de gros : ce qui est déjà dans le panier compte aussi. --}}
                <div class="mt-3 rounded-md bg-surface p-3" id="bulk">
                    <p class="font-semibold">Prix de gros{{ $multi ? ', choix mélangés' : '' }}</p>
                    <ul class="mt-1">
                        @foreach ($bulk as $tier)
                            <li class="flex justify-between gap-3 rounded-md py-1 data-on:bg-success-soft data-on:px-2 data-on:font-semibold data-on:text-on-success-soft" data-min="{{ $tier['min'] }}" data-bulk-price="{{ $tier['price'] }}">
                                <span class="whitespace-nowrap">Dès {{ $tier['min'] }}</span><span class="whitespace-nowrap">{{ gnf($tier['price']) }} la pièce</span></li>
                        @endforeach
                    </ul>
                    @if ($inCart)<p class="mt-1 text-sm text-text-muted">Déjà {{ $inCart }} dans votre panier.</p>@endif
                </div>
            @endif

            @if ($multi)
                <fieldset class="mt-4">
                    <legend class="label">Choisissez</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($product->variants as $variant)
                            @php $ok = $variant->isAvailable(); @endphp
                            <label class="choice px-3 py-2 {{ $ok ? '' : 'cursor-not-allowed text-text-muted line-through opacity-60' }}">
                                <input type="radio" name="variant_id" value="{{ $variant->id }}" class="sr-only"
                                       data-price="{{ $variant->price }}" data-stock="{{ $variant->stock ?? '' }}"
                                       @checked($selected->id === $variant->id) @disabled(! $ok)>
                                {{ $variant->name }}<span class="sr-only">{{ $ok ? '' : ' (épuisé)' }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @else
                <input type="hidden" name="variant_id" value="{{ $available->id }}">
            @endif

            @if ($addons->isNotEmpty())
                {{-- Suppléments payants (ex. flocage) : le texte demandé s'affiche sous la case cochée. --}}
                <fieldset class="mt-4" data-addons>
                    <legend class="label">Suppléments <span class="font-normal text-text-muted">(facultatif)</span></legend>
                    <div class="space-y-2">
                        @foreach ($addons as $addon)
                            @php $checked = in_array($addon['key'], (array) old('addons', []), true); @endphp
                            <div class="rounded-md border border-border has-[:checked]:border-accent">
                                <label class="flex min-h-tap cursor-pointer items-center gap-3 px-3 py-2">
                                    <input type="checkbox" name="addons[]" value="{{ $addon['key'] }}" class="size-5 shrink-0 accent-accent"
                                           data-addon-price="{{ $addon['price'] }}" @checked($checked)
                                           @if ($addon['text']) aria-controls="addon-text-{{ $addon['key'] }}" @endif>
                                    <span class="min-w-0 flex-1">{{ $addon['name'] }}</span>
                                    <span class="shrink-0 font-semibold whitespace-nowrap">{{ $addon['price'] > 0 ? '+ '.gnf($addon['price']) : 'Gratuit' }}</span>
                                </label>
                                @if ($addon['text'])
                                    <div class="px-3 pb-3" id="addon-text-{{ $addon['key'] }}" data-addon-text>
                                        <label class="label text-sm" for="addon-input-{{ $addon['key'] }}">{{ $addon['text'] }}</label>
                                        <input class="input @error('addon_text.'.$addon['key']) is-invalid @enderror" id="addon-input-{{ $addon['key'] }}"
                                               name="addon_text[{{ $addon['key'] }}]" value="{{ old('addon_text.'.$addon['key']) }}"
                                               maxlength="{{ \App\Models\Product::ADDON_TEXT_MAX }}" autocomplete="off">
                                        @error('addon_text.'.$addon['key'])<p class="error">{{ $message }}</p>@enderror
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @error('addons')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
            @endif

            @if (! $soldOut)
                <div class="mt-4 flex items-center gap-3">
                    <label for="quantity" class="label mb-0">Quantité</label>
                    <input class="input w-24 text-center" id="quantity" name="quantity" type="number" inputmode="numeric" min="1"
                           max="{{ $selected->stock ?? \App\Services\Cart::MAX_QUANTITY }}" value="{{ old('quantity', 1) }}">
                    <span class="badge badge-warning" id="low-stock" @unless ($selected->stock !== null && $selected->stock <= \App\Models\Product::LOW_STOCK) hidden @endunless>Plus que&nbsp;<span>{{ $selected->stock }}</span></span>
                </div>
            @endif

            @if ($product->description)
                <div class="mt-5 whitespace-pre-line text-text-muted">{{ $product->description }}</div>
            @endif
        </div>

        <div class="sticky-bar mt-auto lg:static lg:mt-6 lg:p-0 lg:shadow-none">
            @if ($soldOut)
                <button class="btn btn-secondary btn-lg" type="button" disabled>Épuisé</button>
            @elseif (! $store->acceptsOrdersNow())
                <button class="btn btn-secondary btn-lg" type="button" disabled>Boutique fermée</button>
                @if ($closed = $store->closedNotice())<p class="help text-center">{{ $closed }}</p>@endif
            @else
                <button class="btn btn-primary btn-lg" type="submit"><x-icon name="bag" :size="20" /> Ajouter au panier</button>
            @endif
            @if ($cartCount > 0)
                <a href="{{ route('shop.cart', $store) }}" class="mt-2 block text-center text-sm font-semibold text-accent">Voir le panier ({{ $cartCount }}) · {{ gnf($cartTotal) }}</a>
            @endif
        </div>
    </form>
    </div>

    @if ($multi || $addons->isNotEmpty() || $bulk)
        {{-- Prix affiché = choix (ou prix de gros selon la quantité) + suppléments cochés. Sans JavaScript, tout reste visible et le panier fait le calcul. --}}
        <script>
            (() => {
                const form = document.getElementById('add-form');
                const base = {{ $selected->price }};
                const fmt = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' GNF';
                function refresh() {
                    const v = form.querySelector('[name=variant_id]:checked');
                    let total = v ? Number(v.dataset.price) : base;
                    const qty = document.getElementById('quantity');
                    const count = {{ $inCart }} + (qty ? Math.max(1, Number(qty.value) || 1) : 1);
                    let tier = null;
                    document.querySelectorAll('#bulk [data-min]').forEach(li => { delete li.dataset.on; if (count >= Number(li.dataset.min)) tier = li; });
                    if (tier && Number(tier.dataset.bulkPrice) < total) { tier.dataset.on = ''; total = Number(tier.dataset.bulkPrice); }
                    form.querySelectorAll('[data-addon-price]').forEach(box => {
                        if (box.checked) total += Number(box.dataset.addonPrice);
                        const text = box.getAttribute('aria-controls') && document.getElementById(box.getAttribute('aria-controls'));
                        // Champ caché = pas envoyé : un ancien texte ne part pas avec une case décochée.
                        if (text) { text.hidden = !box.checked; text.querySelector('input').disabled = !box.checked; }
                    });
                    document.getElementById('price').textContent = fmt(total);
                }
                form.addEventListener('change', e => {
                    if (e.target.name === 'variant_id') {
                        const stock = e.target.dataset.stock, low = document.getElementById('low-stock'), qty = document.getElementById('quantity');
                        if (qty) qty.max = stock || {{ \App\Services\Cart::MAX_QUANTITY }};
                        if (low) { low.hidden = !(stock !== '' && Number(stock) <= {{ \App\Models\Product::LOW_STOCK }}); low.querySelector('span').textContent = stock; }
                    }
                    if (e.target.name === 'variant_id' || e.target.dataset.addonPrice !== undefined) {
                        refresh();
                        if (e.target.checked && e.target.getAttribute('aria-controls')) document.getElementById(e.target.getAttribute('aria-controls')).querySelector('input').focus();
                    }
                });
                document.getElementById('quantity')?.addEventListener('input', refresh);
                refresh();
            })();
        </script>
    @endif
</x-layouts.shop>
