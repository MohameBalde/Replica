<x-layouts.shop :store="$store" :title="'Avis · '.$store->name">
    <header class="flex h-14 items-center gap-2 px-2">
        <a href="{{ route('shop.show', $store) }}" class="inline-flex min-h-tap min-w-tap items-center justify-center" aria-label="Retour à la boutique"><x-icon name="back" /></a>
        <h1 class="truncate text-lg font-semibold">Avis sur {{ $store->name }}</h1>
    </header>

    @if (! $rating['count'])
        <p class="px-4 py-12 text-center text-text-muted">Pas encore d'avis. Ils viennent des clients dont la commande a été livrée.</p>
    @else
        <section class="section">
            <p class="flex items-baseline gap-2"><span class="text-display font-bold">{{ number_format($rating['average'], 1, ',') }}</span> <x-stars :rating="$rating['average']" class="text-xl" /></p>
            <p class="text-sm text-text-muted">{{ $rating['count'] }} avis, laissés après une commande livrée.</p>
        </section>
        <ul class="divide-y divide-border">
            @foreach ($reviews as $review)
                <li class="px-4 py-4">
                    <p class="flex flex-wrap items-baseline gap-x-2"><span class="font-semibold">{{ $review->author }}</span> <x-stars :rating="$review->rating" /> <span class="ml-auto text-xs text-text-muted">{{ $review->created_at->timezone('Africa/Conakry')->format('d/m/Y') }}</span></p>
                    @if ($item = $review->order->items->first())<p class="text-sm text-text-muted">{{ $item->product_name }}</p>@endif
                    @if ($review->comment)
                        <p class="mt-1 [overflow-wrap:anywhere] {{ $review->comment_hidden ? 'text-sm text-text-muted italic' : '' }}">{{ $review->comment_hidden ? 'Commentaire masqué par la boutique.' : $review->comment }}</p>
                    @endif
                    @if ($review->reply)<p class="mt-2 rounded-md bg-surface p-3 text-sm [overflow-wrap:anywhere]"><strong>{{ $store->name }} :</strong> {{ $review->reply }}</p>@endif
                </li>
            @endforeach
        </ul>
        <div class="p-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.shop>
