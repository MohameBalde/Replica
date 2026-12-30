<x-layouts.shop :store="$store" wide :image="preview_url($store->cover_path) ?? preview_url($products->first(fn ($p) => $p->firstImage)?->firstImage->path)">
    @if ($store->coverUrl())
        <img src="{{ $store->coverUrl() }}" alt="" width="1200" height="480" fetchpriority="high" class="aspect-[5/2] w-full bg-surface object-cover lg:aspect-[4/1]">
    @endif
    <header class="flex items-center gap-3 px-4 pt-5 pb-3 lg:gap-4 lg:px-8 lg:pt-8 lg:pb-5">
        <x-store-logo :store="$store" @class(['size-14 text-xl lg:size-20 lg:text-display', 'shadow-card' => $store->coverUrl()]) />
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-lg font-semibold lg:text-display">{{ $store->name }}</h1>
            <p class="truncate text-sm text-text-muted">{{ $store->city }}{{ $store->description ? ' · '.$store->description : '' }}</p>
            @if ($rating['count'])
                <a href="{{ route('shop.reviews', $store) }}" class="relative inline-flex items-center gap-1 text-sm after:absolute after:-inset-3"><x-stars :rating="$rating['average']" /> <span class="font-semibold">{{ number_format($rating['average'], 1, ',') }}</span> <span class="text-text-muted underline">({{ $rating['count'] }} avis)</span></a>
            @endif
        </div>
        @php $hours = $store->is_open ? $store->openingHours()->status(\Carbon\CarbonImmutable::now()) : null; @endphp
        @php $openNow = $store->is_open && ($hours['open'] ?? true); @endphp
        <span class="badge {{ $openNow ? 'badge-success' : 'badge-warning' }}">{{ $openNow ? 'Ouvert' : 'Fermé' }}</span>
    </header>

    @if ($promo)
        <p class="mx-4 mb-2 rounded-md bg-success-soft px-3 py-2 text-sm font-semibold text-on-success-soft lg:mx-8">🎁 Code {{ $promo->code }} : {{ $promo->label() }}{{ $promo->min_order ? ' dès '.gnf($promo->min_order).' d\'articles' : '' }}. La remise se met toute seule dans le panier.</p>
    @endif

    @if (! $store->is_open)
        <p class="mx-4 mb-2 rounded-md bg-warning-soft lg:mx-8 px-3 py-2 text-sm text-on-warning-soft">La boutique est fermée pour le moment. Vous pouvez regarder les produits ; les commandes reprendront bientôt.</p>
    @elseif ($hours && ! $hours['open'])
        <p class="mx-4 mb-2 rounded-md bg-warning-soft lg:mx-8 px-3 py-2 text-sm text-on-warning-soft">
            {{ $hours['label'] }}.
            {{ $store->closed_outside_hours ? 'Les commandes reprendront à l\'ouverture.' : 'Vous pouvez commander : la boutique vous répondra à l\'ouverture.' }}
        </p>
    @endif
    @if ($hours)
        <details class="mx-4 mb-2 text-sm text-text-muted lg:mx-8">
            <summary class="inline-flex min-h-tap cursor-pointer items-center font-semibold">Horaires{{ $hours['open'] ? ' · '.mb_strtolower($hours['label']) : '' }} <span aria-hidden="true" class="ml-1">▾</span></summary>
            <ul class="pb-2">@foreach ($store->openingHours()->lines() as $line)<li>{{ $line }}</li>@endforeach</ul>
        </details>
    @endif

    <x-flash />

    @if ($categories->isNotEmpty())
        <nav class="flex gap-5 overflow-x-auto border-b border-border px-4 lg:gap-7 lg:px-8" aria-label="Catégories">
            <a href="{{ route('shop.show', $store) }}" @if (! $categoryId) aria-current="page" @endif
               class="whitespace-nowrap py-3 text-sm font-semibold {{ ! $categoryId ? 'text-accent shadow-[inset_0_-2px_0_var(--color-accent)]' : 'text-text-muted' }}">Tout</a>
            @foreach ($categories as $category)
                <a href="{{ route('shop.show', [$store, 'cat' => $category->id]) }}" @if ($categoryId === $category->id) aria-current="page" @endif
                   class="whitespace-nowrap py-3 text-sm font-semibold {{ $categoryId === $category->id ? 'text-accent shadow-[inset_0_-2px_0_var(--color-accent)]' : 'text-text-muted' }}">{{ $category->name }}</a>
            @endforeach
        </nav>
    @endif

    @if ($products->isEmpty())
        <div class="px-4 py-16 text-center">
            <p class="text-lg font-semibold">Cette boutique prépare ses produits.</p>
            <p class="mt-2 text-text-muted">Revenez bientôt !</p>
        </div>
    @else
        <ul class="grid grid-cols-2 gap-3 p-4 md:grid-cols-3 lg:grid-cols-4 lg:gap-5 lg:p-8">
            @foreach ($products as $product)
                @php $stock = $product->totalStock(); $soldOut = $product->isSoldOut(); @endphp
                <li>
                    <a href="{{ route('shop.product', [$store, $product]) }}" class="card block h-full overflow-hidden">
                        <div class="grid aspect-square place-items-center bg-surface text-3xl font-bold text-text-muted {{ $soldOut ? 'opacity-50 grayscale' : '' }}">
                            @if ($product->firstImage)
                                <img src="{{ asset('storage/'.$product->firstImage->thumb_path) }}" alt="{{ $product->name }}" loading="lazy" class="size-full object-cover">
                            @else
                                <span aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 2)) }}</span>
                            @endif
                        </div>
                        <div class="p-2.5">
                            <p class="line-clamp-2 text-sm lg:text-base">{{ $product->name }}</p>
                            <p class="price mt-1">{{ $product->variants->min('price') !== $product->variants->max('price') ? 'Dès ' : '' }}{{ gnf($product->fromPrice()) }}</p>
                            @if ($tier = $product->bulkList()[0] ?? null)<p class="text-xs text-text-muted">{{ gnf($tier['price']) }} dès {{ $tier['min'] }}</p>@endif
                            @if ($soldOut)
                                <span class="badge badge-neutral mt-1.5">Épuisé</span>
                            @elseif ($stock !== null && $stock <= \App\Models\Product::LOW_STOCK)
                                <span class="badge badge-warning mt-1.5">Plus que {{ $stock }}</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @include('shop._cart_bar')
</x-layouts.shop>
