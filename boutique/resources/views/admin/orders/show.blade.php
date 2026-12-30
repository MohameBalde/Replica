<x-layouts.admin :title="'Commande #'.$order->number" :back="route('admin.orders.index')">
    <section class="section">
        <div class="flex flex-wrap gap-1.5">@include('admin.orders._badges')</div>
        <p class="mt-2 text-sm text-text-muted">
            Reçue le {{ $order->created_at->timezone('Africa/Conakry')->format('d/m/Y à H:i') }}
            @if ($order->sourceLabel())· {{ $order->sourceLabel() }}{{ $order->campaign ? ' ('.$order->campaign.')' : '' }}@endif
        </p>
        @if (! $order->whatsapp_sent_at && $order->status === 'pending')
            {{-- Commande enregistrée, jamais envoyée : une relance suffit souvent à la récupérer. --}}
            <div class="mt-3 rounded-md bg-warning-soft p-3 text-on-warning-soft">
                <p class="font-semibold">Le client n'a pas envoyé sa commande sur WhatsApp.</p>
                <p class="text-sm">{{ $order->reminded_at ? 'Relancé le '.$order->reminded_at->timezone('Africa/Conakry')->format('d/m à H:i').'.' : 'Il a peut-être hésité : un message suffit souvent.' }}</p>
                <form method="POST" action="{{ route('admin.orders.remind', $order->id) }}" target="_blank" rel="noopener" class="mt-3">
                    @csrf
                    <button class="btn {{ $order->reminded_at ? 'btn-secondary' : 'btn-whatsapp' }}" type="submit"><x-icon name="message" :size="18" /> {{ $order->reminded_at ? 'Relancer encore' : 'Relancer le client' }}</button>
                </form>
            </div>
        @elseif (! $order->whatsapp_sent_at)
            <p class="mt-2 text-sm text-text-muted">Le client n'a pas envoyé le message WhatsApp.</p>
        @endif
    </section>

    @include('admin.orders._courier')

    <section class="section">
        <h2 class="section-title">Client</h2>
        <p class="font-semibold">
            @if ($order->customer && ! $currentMember)
                <a class="text-accent" href="{{ route('admin.customers.show', $order->customer->id) }}">{{ $order->customer_name }}</a>
                @if ($order->customer->cash_on_delivery_blocked)<span class="badge badge-danger ml-1">Paiement avant livraison</span>@endif
            @else
                {{ $order->customer_name }}
                @if ($order->customer?->cash_on_delivery_blocked)<span class="badge badge-danger ml-1">Paiement avant livraison</span>@endif
            @endif
        </p>
        <p class="text-text-muted">{{ phone_display($order->customer_phone) }}</p>
        <p class="mt-1">{{ $order->delivery_method_name }}@if ($order->address) · {{ $order->address }}@endif</p>
        @include('admin.orders._schedule')
        @include('admin.orders._answers')
        @if ($order->note)<p class="mt-2 rounded-md bg-surface p-3 text-sm">« {{ $order->note }} »</p>@endif
        @if ($order->internal_note)<p class="mt-2 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft"><span class="font-semibold">Note interne :</span> {{ $order->internal_note }}</p>@endif
    </section>

    {{-- Messages prêts : un clic ouvre WhatsApp avec le texte, le commerçant n'a plus qu'à envoyer. --}}
    <section class="section">
        <h2 class="section-title">Écrire au client sur WhatsApp</h2>
        <ul class="space-y-2">
            @foreach ($messages as $key => $m)
                <li>
                    <a href="{{ $m['url'] }}" target="_blank" rel="noopener" data-message="{{ $key }}"
                       class="flex min-h-tap items-center gap-3 rounded-md border border-border px-3 py-2.5 hover:bg-surface">
                        <span class="grid size-9 shrink-0 place-items-center rounded-pill bg-whatsapp text-on-whatsapp"><x-icon name="message" :size="18" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $m['label'] }}</span>
                            <span class="line-clamp-2 text-sm text-text-muted">{{ \Illuminate\Support\Str::after($m['text'], "\n") }}</span>
                        </span>
                        <x-icon name="external" :size="16" class="shrink-0 text-text-muted" />
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-3 flex flex-wrap gap-x-5">
            <a href="{{ $writeToCustomerUrl }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent" target="_blank" rel="noopener">Message libre →</a>
            <a href="{{ route('admin.orders.print', $order->id) }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent" target="_blank" rel="noopener">Imprimer la facture (ou PDF) →</a>
        </div>
    </section>

    @if ($order->review)
        <section class="section">
            <h2 class="section-title">Avis du client</h2>
            <p><x-stars :rating="$order->review->rating" /></p>
            @if ($order->review->comment)<p class="mt-1 [overflow-wrap:anywhere]">« {{ $order->review->comment }} »</p>@endif
            @unless ($currentMember)<a href="{{ route('admin.reviews.index') }}" class="inline-flex min-h-tap items-center text-sm font-semibold text-accent">Répondre →</a>@endunless
        </section>
    @endif

    @if ($order->paymentProofs->isNotEmpty())
        <section class="section">
            <h2 class="section-title">Captures de paiement</h2>
            <p class="mb-3 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">Une capture peut être fausse : {{ $currentMember ? 'donnez le n° de transaction au patron, il vérifie dans ses SMS '.$order->paymentLabel().' que '.gnf($order->total).' sont bien arrivés.' : 'cherchez le n° de transaction dans vos SMS '.$order->paymentLabel().' et vérifiez que '.gnf($order->total).' sont bien arrivés.' }}</p>
            <ul class="grid grid-cols-2 gap-3">
                @foreach ($order->paymentProofs as $proof)
                    <li>
                        <a href="{{ route('admin.orders.proof', [$order->id, $proof->id]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('admin.orders.proof', [$order->id, $proof->id]) }}" alt="Capture de paiement du {{ $proof->created_at->format('d/m H:i') }}"
                                 class="aspect-[3/4] w-full rounded-md border border-border object-cover" loading="lazy">
                        </a>
                        <p class="mt-1 text-xs text-text-muted">{{ $proof->created_at->timezone('Africa/Conakry')->format('d/m H:i') }}</p>
                        @if ($proof->reference)
                            <p class="text-xs text-text-muted">N° de transaction</p>
                            <p class="font-mono text-sm font-bold break-all select-all">{{ $proof->reference }}</p>
                            @if ($reused->has($proof->reference))
                                <p class="mt-1 rounded-md bg-danger-soft p-2 text-xs font-semibold text-on-danger-soft">Attention : même n° que la commande
                                    @foreach ($reused[$proof->reference] as $other)<a class="underline" href="{{ route('admin.orders.show', $other->id) }}">#{{ $other->number }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="section">
        <h2 class="section-title">Articles</h2>
        @include('shop._summary', ['items' => $order->items, 'order' => $order])
    </section>

    @unless ($order->isCancelled())
        <section class="section">
            <h2 class="section-title">Mettre à jour</h2>
            @if ($order->isCashOnDelivery())
                <p class="mb-3 rounded-md bg-accent-soft p-3 text-sm text-accent-strong">Paiement à la livraison : marquez « Payée » quand vous avez encaissé {{ gnf($order->total) }}.</p>
            @else
                <p class="mb-3 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">{{ $currentMember ? 'Demandez au patron si l\'argent est bien arrivé avant de marquer « Payée ».' : 'Vérifiez sur votre téléphone que l\'argent est bien arrivé avant de marquer « Payée ».' }} Une capture d'écran peut être fausse.</p>
            @endif
            <form method="POST" action="{{ route('admin.orders.statuses', $order->id) }}">
                @csrf @method('PATCH')
                @foreach ([['status', 'Commande', array_diff_key(\App\Models\Order::STATUSES, ['cancelled' => 1])], ['payment_status', 'Paiement', \App\Models\Order::PAYMENT_STATUSES], ['fulfillment_status', 'Livraison', \App\Models\Order::FULFILLMENT_STATUSES]] as [$field, $label, $options])
                    <div class="field">
                        <label class="label" for="{{ $field }}">{{ $label }}</label>
                        <select class="input" id="{{ $field }}" name="{{ $field }}">
                            @foreach ($options as $value => $text)
                                <option value="{{ $value }}" @selected($order->$field === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <button class="btn btn-primary" type="submit">Enregistrer</button>
            </form>
            <form method="POST" action="{{ route('admin.orders.cancel', $order->id) }}" class="mt-3" onsubmit="return confirm('Annuler la commande #{{ $order->number }} ? Le stock sera remis.')">
                @csrf
                <button class="btn btn-danger" type="submit">Annuler la commande</button>
            </form>
        </section>
    @endunless

    {{-- Qui a fait quoi : pour le patron. --}}
    @if (! $currentMember && $order->events->isNotEmpty())
        <section class="section border-b-0">
            <details>
                <summary class="flex min-h-tap cursor-pointer items-center font-semibold">Historique ({{ $order->events->count() }}) ▾</summary>
                <ul class="divide-y divide-border text-sm">
                    @foreach ($order->events as $event)
                        <li class="flex items-baseline justify-between gap-3 py-2">
                            <span class="min-w-0 [overflow-wrap:anywhere]"><strong>{{ $event->author }}</strong><span class="block">{{ $event->action }}</span></span>
                            <span class="shrink-0 text-text-muted">{{ $event->created_at->timezone('Africa/Conakry')->format('d/m H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        </section>
    @endif
</x-layouts.admin>
