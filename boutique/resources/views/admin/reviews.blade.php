<x-layouts.admin title="Avis des clients" :back="route('admin.orders.index')">
    @if (! $rating['count'])
        <div class="px-4 py-12 text-center">
            <p class="text-lg font-semibold">Pas encore d'avis.</p>
            <p class="mt-2 text-text-muted">Quand une commande est livrée, ouvrez-la et envoyez « Remercier le client » : le message contient le lien pour donner son avis.</p>
        </div>
    @else
        <section class="section">
            <p class="flex items-baseline gap-2"><span class="text-display font-bold">{{ number_format($rating['average'], 1, ',') }}</span> <x-stars :rating="$rating['average']" class="text-xl" /></p>
            <p class="text-sm text-text-muted">{{ $rating['count'] }} avis. Seuls les clients livrés peuvent noter. Vous pouvez répondre ou masquer un commentaire ; la note, elle, reste comptée.</p>
            <a href="{{ route('shop.reviews', $store) }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent" target="_blank" rel="noopener">Voir la page des clients →</a>
        </section>
        <ul class="divide-y divide-border">
            @foreach ($reviews as $review)
                <li class="px-4 py-4">
                    <p class="flex flex-wrap items-baseline gap-x-2"><span class="font-semibold">{{ $review->author }}</span> <x-stars :rating="$review->rating" />
                        <a class="ml-auto text-sm font-semibold text-accent" href="{{ route('admin.orders.show', $review->order->id) }}">#{{ $review->order->number }}</a></p>
                    @if ($review->comment)
                        <p class="mt-1 [overflow-wrap:anywhere]">{{ $review->comment }}@if ($review->comment_hidden) <span class="badge badge-warning">Masqué</span>@endif</p>
                    @endif
                    <details class="mt-1" @if ($review->reply) open @endif>
                        <summary class="inline-flex min-h-tap cursor-pointer items-center text-sm font-semibold text-accent">{{ $review->reply ? 'Votre réponse' : 'Répondre' }}</summary>
                        <form method="POST" action="{{ route('admin.reviews.reply', $review->id) }}">
                            @csrf @method('PUT')
                            <label class="sr-only" for="reply-{{ $review->id }}">Votre réponse à {{ $review->author }}</label>
                            <textarea class="input" id="reply-{{ $review->id }}" name="reply" rows="2" maxlength="500" placeholder="Merci ! À bientôt.">{{ $review->reply }}</textarea>
                            <button class="btn btn-secondary mt-2" type="submit">Publier la réponse</button>
                        </form>
                    </details>
                    @if ($review->comment)
                        <form method="POST" action="{{ route('admin.reviews.comment', $review->id) }}">
                            @csrf
                            <button class="inline-flex min-h-tap items-center text-sm text-text-muted underline" type="submit">{{ $review->comment_hidden ? 'Montrer le commentaire' : 'Masquer le commentaire' }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="p-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.admin>
