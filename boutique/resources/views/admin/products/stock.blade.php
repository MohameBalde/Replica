@php $tracked = $product->track_stock && $product->variants->contains(fn ($v) => $v->stock !== null); @endphp
<x-layouts.admin title="Stock" :back="route('admin.products.index')">
    <section class="section">
        <div class="flex items-center gap-3">
            @if ($product->firstImage)
                <img src="{{ asset('storage/'.$product->firstImage->thumb_path) }}" alt="" class="size-14 shrink-0 rounded-md object-cover">
            @endif
            <div class="min-w-0">
                <p class="font-semibold [overflow-wrap:anywhere]">{{ $product->name }}</p>
                <p class="text-sm text-text-muted">{{ gnf($product->fromPrice()) }}</p>
            </div>
        </div>
        @if ($tracked)
            <form method="POST" action="{{ route('admin.products.stock.update', $product->id) }}" class="mt-4" novalidate>
                @csrf @method('PUT')
                <ul class="divide-y divide-border">
                    @foreach ($product->variants as $variant)
                        @continue ($variant->stock === null)
                        @php $label = $variant->name === 'Standard' ? 'En stock' : $variant->name; @endphp
                        <li class="flex items-center gap-2 py-3" data-stock>
                            <label class="min-w-0 flex-1 font-semibold [overflow-wrap:anywhere]" for="s{{ $variant->id }}">{{ $label }}</label>
                            <input type="hidden" name="before[{{ $variant->id }}]" value="{{ $variant->stock }}">
                            <button type="button" class="btn btn-secondary w-auto min-w-tap px-0 text-xl" data-step="-1" aria-label="Un de moins, {{ $label }}">−</button>
                            <input class="input w-20 text-center tabular-nums @error('stock.'.$variant->id) is-invalid @enderror" id="s{{ $variant->id }}" name="stock[{{ $variant->id }}]" type="number" inputmode="numeric" min="0" max="1000000" value="{{ old('stock.'.$variant->id, $variant->stock) }}">
                            <button type="button" class="btn btn-secondary w-auto min-w-tap px-0 text-xl" data-step="1" aria-label="Un de plus, {{ $label }}">+</button>
                        </li>
                    @endforeach
                </ul>
                <button class="btn btn-primary mt-3" type="submit">Enregistrer le stock</button>
                <p class="help">Les commandes en attente sont déjà décomptées : entrez ce qui reste à vendre.</p>
            </form>
            <script>
                document.querySelectorAll('[data-stock]').forEach((row) => {
                    const field = row.querySelector('input[type=number]');
                    row.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => { field.value = Math.max(0, (parseInt(field.value, 10) || 0) + Number(b.dataset.step)); }));
                });
            </script>
        @else
            <p class="mt-4 rounded-md bg-surface p-3 text-sm">Le stock de ce produit n'est pas suivi : il reste toujours en vente. {{ $currentMember && ! $currentMember->can_edit_products ? 'Votre patron peut l\'activer dans la fiche du produit.' : 'Pour le suivre, entrez une quantité dans la fiche du produit.' }}</p>
        @endif
        @if (! $currentMember || $currentMember->can_edit_products)
            <a href="{{ route('admin.products.edit', $product->id) }}" class="mt-2 inline-flex min-h-tap items-center text-sm font-semibold text-accent">Modifier la fiche du produit →</a>
        @endif
    </section>

    @if ($movements->isNotEmpty())
        <section class="section border-b-0">
            <h2 class="section-title">Derniers changements</h2>
            <ul class="divide-y divide-border text-sm">
                @foreach ($movements as $m)
                    <li class="flex items-baseline gap-3 py-2">
                        <span class="w-12 shrink-0 text-right font-bold tabular-nums">{{ $m->delta > 0 ? '+' : '−' }}{{ abs($m->delta) }}</span>
                        <span class="min-w-0 flex-1 [overflow-wrap:anywhere]">
                            {{ \App\Models\StockMovement::REASONS[$m->reason] ?? $m->reason }}@if ($m->order) · <a class="font-semibold text-accent" href="{{ route('admin.orders.show', $m->order->id) }}">commande #{{ $m->order->number }}</a>@endif
                            <span class="block text-text-muted">{{ collect([$m->variant && $m->variant->name !== 'Standard' ? $m->variant->name : null, $m->author])->filter()->implode(' · ') }}</span>
                        </span>
                        <span class="shrink-0 text-text-muted">{{ $m->created_at->timezone('Africa/Conakry')->format('d/m H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.admin>
