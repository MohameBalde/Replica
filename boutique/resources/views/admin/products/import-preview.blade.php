@php
    $new = $plan['new'];
    $changed = array_filter($plan['known'], fn ($k) => $k['changes'] !== []);
    $restocked = array_filter($plan['known'], fn ($k) => $k['stock_changes'] !== []);
    $s = fn (int $n) => $n > 1 ? 's' : '';
    $nothing = ! $new && ! $plan['known'];
@endphp
<x-layouts.admin title="Vérifier la liste" :back="route('admin.products.import')">
    <form method="POST" action="{{ route('admin.products.import.apply', $token) }}" onsubmit="this.querySelector('[type=submit]').disabled = true">
        @csrf
        <div class="p-4">
            <ul class="space-y-1">
                @if ($new)<li class="flex gap-2"><x-icon name="check" :size="20" class="mt-0.5 shrink-0 text-accent" /> <span><strong>{{ count($new) }}</strong> produit{{ $s(count($new)) }} à ajouter</span></li>@endif
                @if ($plan['known'])<li class="flex gap-2"><x-icon name="check" :size="20" class="mt-0.5 shrink-0 text-accent" /> <span><strong>{{ count($plan['known']) }}</strong> déjà dans votre boutique, avec des changements</span></li>@endif
                @if ($plan['same'])<li class="flex gap-2 text-text-muted"><x-icon name="minus" :size="20" class="mt-0.5 shrink-0" /> <span>{{ $plan['same'] }} déjà dans votre boutique, sans changement</span></li>@endif
            </ul>

            @if ($plan['errors'])
                <div class="mt-4 rounded-md bg-warning-soft p-3 text-on-warning-soft" role="alert">
                    <p class="font-semibold">{{ count($plan['errors']) }} ligne{{ $s(count($plan['errors'])) }} à corriger : {{ count($plan['errors']) > 1 ? 'elles ne seront' : 'elle ne sera' }} pas enregistrée{{ $s(count($plan['errors'])) }}</p>
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach (array_slice($plan['errors'], 0, 30) as $error)
                            <li class="break-words">Ligne {{ $error['line'] }}{{ $error['name'] !== '' ? ', « '.\Illuminate\Support\Str::limit($error['name'], 60).' »' : '' }} : {{ $error['message'] }}</li>
                        @endforeach
                        @if (count($plan['errors']) > 30)<li>… et {{ count($plan['errors']) - 30 }} autres.</li>@endif
                    </ul>
                </div>
            @endif
            @if ($plan['over'])
                <div class="mt-4 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">
                    <p>Votre formule permet {{ $max }} produits : {{ count($plan['over']) }} ne {{ count($plan['over']) > 1 ? 'seront' : 'sera' }} pas ajouté{{ $s(count($plan['over'])) }} ({{ \Illuminate\Support\Str::limit(implode(', ', $plan['over']), 120) }}).
                        <a class="font-semibold underline" href="{{ route('admin.subscription') }}">Voir les formules</a></p>
                </div>
            @endif
        </div>

        @if ($new)
            <section class="border-t-8 border-surface p-4">
                <h2 class="section-title">À ajouter ({{ count($new) }})</h2>
                <ul class="divide-y divide-border">
                    @foreach ($new as $item)
                        @php
                            $prices = array_column($item['variants'], 'price');
                            $stocks = array_column($item['variants'], 'stock');
                            $choices = $item['variants'][0]['name'] === 'Standard' && count($item['variants']) === 1 ? [] : array_column($item['variants'], 'name');
                        @endphp
                        <li class="flex gap-3 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold break-words">{{ $item['name'] }}</p>
                                <p class="text-sm break-words text-text-muted">{{ implode(' · ', array_filter([$item['category'], $choices ? \Illuminate\Support\Str::limit(implode(', ', $choices), 80) : '', $stocks[0] === null ? '' : array_sum($stocks).' en stock'])) }}</p>
                            </div>
                            <p class="price shrink-0">{{ min($prices) !== max($prices) ? 'Dès ' : '' }}{{ gnf(min($prices)) }}</p>
                        </li>
                    @endforeach
                </ul>
                @if ($plan['categories'])
                    <p class="help">Nouvelle{{ $s(count($plan['categories'])) }} catégorie{{ $s(count($plan['categories'])) }} : {{ \Illuminate\Support\Str::limit(implode(', ', $plan['categories']), 200) }}.</p>
                @endif
                <label class="mt-3 flex min-h-tap items-center gap-3">
                    <span class="flex-1"><span class="block font-semibold">Visibles tout de suite</span>
                        <span class="text-sm text-text-muted">Coupez pour ajouter d'abord les photos.</span></span>
                    <span class="switch"><input type="checkbox" role="switch" name="visible" value="1" checked><span></span></span>
                </label>
            </section>
        @endif

        @if ($plan['known'])
            <section class="border-t-8 border-surface p-4">
                <h2 class="section-title">À modifier ({{ count($plan['known']) }})</h2>
                <ul class="divide-y divide-border">
                    @foreach ($plan['known'] as $item)
                        <li class="py-2.5">
                            <p class="font-semibold break-words">{{ $item['product']->name }}</p>
                            @foreach ([...$item['changes'], ...$item['stock_changes']] as $change)<p class="text-sm break-words text-text-muted">{{ $change }}</p>@endforeach
                        </li>
                    @endforeach
                </ul>
                @if ($changed)
                    <label class="mt-3 flex min-h-tap items-center gap-3">
                        <span class="flex-1"><span class="block font-semibold">Changer les prix et les fiches</span>
                            <span class="text-sm text-text-muted">{{ count($changed) }} produit{{ $s(count($changed)) }}. Le stock ne bouge pas.</span></span>
                        <span class="switch"><input type="checkbox" role="switch" name="update" value="1" checked><span></span></span>
                    </label>
                @endif
                @if ($restocked)
                    <label class="mt-3 flex min-h-tap items-center gap-3">
                        <span class="flex-1"><span class="block font-semibold">Remplacer le stock</span>
                            <span class="text-sm text-text-muted">{{ count($restocked) }} produit{{ $s(count($restocked)) }}. Seulement si votre liste compte déjà les dernières ventes.</span></span>
                        <span class="switch"><input type="checkbox" role="switch" name="stock" value="1"><span></span></span>
                    </label>
                @endif
            </section>
        @endif

        @if ($nothing)
            <div class="p-4 pt-0"><a href="{{ route('admin.products.import') }}" class="btn btn-primary btn-lg">Reprendre ma liste</a></div>
        @else
            {{-- Téléphone : au-dessus du menu du bas (h-16). --}}
            <div class="sticky-bar bottom-16 lg:bottom-0">
                <button class="btn btn-primary btn-lg" type="submit">{{ $new && $plan['known'] ? 'Enregistrer la liste' : ($new ? 'Ajouter '.count($new).' produit'.$s(count($new)) : 'Enregistrer les changements') }}</button>
            </div>
        @endif
    </form>
</x-layouts.admin>
