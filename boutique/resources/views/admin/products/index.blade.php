<x-layouts.admin title="Produits" wide>
    {{-- Juste après un ajout : le moment de le faire savoir, avec la photo et le lien. --}}
    @if ($added)
        @php
            $link = route('shop.product', [$currentStore, $added]).'?src=whatsapp';
            $shareText = session('added_text') ?: $added->name.' : '.gnf($added->fromPrice()).'. Commandez ici 👇';
        @endphp
        <section class="card m-4 p-4 lg:mx-4">
            <div class="flex items-center gap-3">
                @if ($added->firstImage)
                    <img src="{{ asset('storage/'.$added->firstImage->thumb_path) }}" alt="" class="size-16 shrink-0 rounded-md object-cover">
                @endif
                <p class="min-w-0 flex-1 font-semibold">« {{ $added->name }} » est dans votre boutique.@unless ($added->firstImage) <span class="block text-sm font-normal text-text-muted">Il n'a pas de photo : touchez-le dans la liste pour en ajouter une.</span>@endunless</p>
            </div>
            <label class="label mt-3" for="added-text">Faites-le savoir à vos clients</label>
            <textarea class="input" id="added-text" rows="2" maxlength="300">{{ $shareText }}</textarea>
            <a href="https://wa.me/?text={{ rawurlencode($shareText."\n".$link) }}" target="_blank" rel="noopener" class="btn btn-whatsapp mt-3"
               data-partager="added-text" data-link="{{ $link }}" @if ($added->firstImage) data-photo="{{ asset('storage/'.$added->firstImage->path) }}" @endif>
                <x-icon name="share" :size="20" /> Partager sur WhatsApp
            </a>
        </section>
        @vite('resources/js/produit.js')
    @endif
    @if (! $currentMember || $currentMember->can_edit_products)
    <div class="p-4 lg:flex lg:flex-row-reverse lg:items-center lg:justify-between">
        <a href="{{ route('admin.products.create') }}" class="btn btn-primary lg:w-auto lg:px-6"><x-icon name="plus" :size="20" /> Ajouter un produit</a>
        <div class="mt-1 flex flex-wrap justify-center gap-x-6 lg:mt-0">
            <a href="{{ route('admin.products.import') }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent">Importer une liste</a>
            <a href="{{ route('admin.categories.index') }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent">Gérer les catégories</a>
        </div>
    </div>
    @else
        <p class="p-4 text-sm text-text-muted">Touchez un produit pour corriger son stock.</p>
    @endif

    @if ($total > 8 || $noPhoto || $search !== '')
        <form method="GET" action="{{ route('admin.products.index') }}" role="search" class="flex gap-2 px-4 pb-3 pt-1">
            <label class="sr-only" for="q">Chercher un produit</label>
            <input class="input min-w-0 flex-1" type="search" id="q" name="q" value="{{ $search }}" maxlength="80" placeholder="Chercher un produit">
            <button class="btn btn-secondary w-auto shrink-0 px-4" type="submit">Chercher</button>
        </form>
        @if ($withoutPhoto || $noPhoto || $search !== '')
            <div class="flex flex-wrap gap-2 px-4 pb-3" role="group" aria-label="Filtrer les produits">
                @foreach ([['Tous ('.$total.')', [], ! $noPhoto && $search === ''], ['Sans photo ('.$withoutPhoto.')', ['photo' => 'sans'], $noPhoto]] as [$label, $query, $on])
                    <a href="{{ route('admin.products.index', $query) }}" @if ($on) aria-current="true" @endif
                       class="inline-flex min-h-8 items-center rounded-pill px-3 text-sm font-semibold {{ $on ? 'bg-accent text-on-accent' : 'bg-surface text-text-muted' }}">{{ $label }}</a>
                @endforeach
            </div>
        @endif
    @endif

    @if ($products->isEmpty() && $total)
        <p class="px-4 py-12 text-center text-text-muted">{{ $noPhoto && $search === '' ? 'Tous vos produits ont une photo. Bravo !' : 'Aucun produit trouvé.' }}</p>
    @elseif ($products->isEmpty())
        <div class="px-4 py-12 text-center">
            <p class="text-lg font-semibold">Ajoutez votre premier produit en 1 minute.</p>
            <p class="mt-2 text-text-muted">Un nom, un prix, et vos clients peuvent déjà commander.</p>
        </div>
    @else
        <ul class="divide-y divide-border border-y border-border">
            @foreach ($products as $product)
                @php $stock = $product->totalStock(); @endphp
                <li>
                    <a href="{{ route('admin.products.edit', $product->id) }}" class="flex items-center gap-3 px-4 py-3">
                        @if ($product->firstImage)
                            <img src="{{ asset('storage/'.$product->firstImage->thumb_path) }}" alt="" class="size-12 shrink-0 rounded-md object-cover" loading="lazy">
                        @else
                            <span class="grid size-12 shrink-0 place-items-center rounded-md bg-surface text-sm font-bold text-text-muted" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 2)) }}</span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold">{{ $product->name }}</p>
                            <p class="text-sm text-text-muted">{{ $product->category?->name ?? 'Sans catégorie' }}@if ($product->variants->count() > 1) · {{ $product->variants->count() }} choix @endif</p>
                        </div>
                        <div class="text-right">
                            <p class="price">{{ gnf($product->fromPrice()) }}</p>
                            <div class="mt-1 flex justify-end gap-1">
                                @unless ($product->is_visible)<span class="badge badge-neutral">Masqué</span>@endunless
                                @if ($stock === null)
                                    <span class="badge badge-neutral">Stock non suivi</span>
                                @elseif ($stock <= 0)
                                    <span class="badge badge-danger">Épuisé</span>
                                @elseif ($stock <= \App\Models\Product::LOW_STOCK)
                                    <span class="badge badge-warning">Plus que {{ $stock }}</span>
                                @else
                                    <span class="badge badge-success">{{ $stock }} en stock</span>
                                @endif
                            </div>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
