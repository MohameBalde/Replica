{{-- Fiche course du livreur : une seule page, gros boutons, lisible au soleil et avec peu de réseau. --}}
@php $amount = $order->amountToCollect(); @endphp
<x-layouts.shop :store="$store" :title="'Course #'.$order->number.' · '.$store->name" description="Fiche de livraison.">
    <header class="px-4 pt-6 pb-2">
        <p class="flex items-center gap-2 text-sm font-semibold text-text-muted"><x-store-logo :store="$store" class="size-9 text-base" /> {{ $store->name }}</p>
        <h1 class="text-xl font-bold">Course #{{ $order->number }}</h1>
    </header>

    <x-flash />

    @if ($order->isCancelled())
        <p class="toast bg-danger-soft text-on-danger-soft">Cette commande est annulée : ne la livrez pas. Appelez la boutique.</p>
    @elseif ($order->delivered_at || $order->fulfillment_status === 'fulfilled')
        <section class="section">
            <p class="text-lg font-bold">Livraison enregistrée 👍</p>
            <p class="mt-1 text-text-muted">
                @if ($amount)Remettez <strong class="text-text">{{ gnf($amount) }}</strong> à {{ $store->name }}.@else Merci ! La boutique est prévenue.@endif
            </p>
        </section>
    @elseif (! $open)
        <p class="toast bg-warning-soft text-on-warning-soft">Ce lien n'est plus valable. Demandez-en un nouveau à la boutique.</p>
    @else
        <section class="section">
            <div class="rounded-md p-4 {{ $amount === 0 ? 'bg-success-soft text-on-success-soft' : 'bg-warning-soft text-on-warning-soft' }}">
                @if ($amount === null)
                    <p class="text-lg font-bold">Argent : appelez la boutique avant de livrer</p>
                    <p class="text-sm">Le paiement de cette commande n'est pas encore confirmé.</p>
                @elseif ($amount === 0)
                    <p class="text-lg font-bold">Déjà payé : rien à encaisser</p>
                @else
                    <p class="text-sm font-semibold">À encaisser</p>
                    <p class="text-display font-bold">{{ gnf($amount) }}</p>
                @endif
            </div>
        </section>

        <section class="section">
            <h2 class="section-title">Client</h2>
            <p class="text-lg font-semibold">{{ $order->customer_name }}</p>
            <p class="text-text-muted">{{ phone_display($order->customer_phone) }}</p>
            <div class="mt-3 grid grid-cols-2 gap-2">
                <a href="tel:+{{ $order->customer_phone }}" class="btn btn-primary"><x-icon name="phone" :size="18" /> Appeler</a>
                <a href="{{ \App\Services\WhatsAppMessage::url($order->customer_phone, 'Bonjour '.$order->customer_name.', je suis le livreur de '.$store->name.' pour votre commande #'.$order->number.'.') }}"
                   class="btn btn-whatsapp" target="_blank" rel="noopener"><x-icon name="message" :size="18" /> WhatsApp</a>
            </div>
        </section>

        <section class="section">
            @if ($order->deliver_on)
                <h2 class="section-title">À livrer</h2>
                <p class="mb-4 text-lg font-semibold">{{ ucfirst($order->deliveryTime()) }}</p>
            @endif
            <h2 class="section-title">Adresse</h2>
            <p class="text-lg [overflow-wrap:anywhere]">{{ $order->address }}</p>
            @include('admin.orders._answers')
            @if ($order->note)<p class="mt-2 rounded-md bg-surface p-3 text-sm [overflow-wrap:anywhere]">« {{ $order->note }} »</p>@endif
            @if ($order->mapUrl())
                <a href="{{ $order->mapUrl() }}" class="btn btn-secondary mt-3" target="_blank" rel="noopener noreferrer"><x-icon name="pin" :size="18" /> Ouvrir la position</a>
            @endif
        </section>

        <section class="section">
            <h2 class="section-title">Colis</h2>
            <ul class="space-y-1">
                @foreach ($order->items as $item)
                    <li class="flex gap-2"><span class="font-bold">{{ $item->quantity }} ×</span> <span class="min-w-0">{{ $item->label() }}@if ($item->options)<span class="block text-sm text-text-muted">{{ $item->optionsLabel() }}</span>@endif</span></li>
                @endforeach
            </ul>
        </section>

        <section class="section">
            <form method="POST" action="{{ route('courier.delivered', $order->courier_token) }}"
                  onsubmit="return confirm('{{ $amount ? 'Colis remis et '.gnf($amount).' encaissés ?' : 'Colis remis au client ?' }}') && (this.querySelector('button').disabled = true)">
                @csrf
                <button class="btn btn-primary btn-lg" type="submit"><x-icon name="check" :size="20" /> J'ai livré</button>
            </form>
            @if ($order->courier_issue)
                <p class="mt-3 rounded-md bg-surface p-3 text-sm">Signalé à la boutique : <strong>{{ \App\Models\Order::COURIER_ISSUES[$order->courier_issue] }}</strong> ({{ $order->courier_issue_at->timezone('Africa/Conakry')->format('d/m à H:i') }}).</p>
            @endif
            <details class="mt-3 rounded-md border border-border">
                <summary class="flex min-h-tap cursor-pointer items-center px-3 font-semibold">Un problème ? <span class="ml-auto text-text-muted" aria-hidden="true">▾</span></summary>
                <form method="POST" action="{{ route('courier.issue', $order->courier_token) }}" class="grid gap-2 p-3 pt-0">
                    @csrf
                    @foreach (\App\Models\Order::COURIER_ISSUES as $key => $label)
                        <button class="btn btn-secondary" type="submit" name="issue" value="{{ $key }}">{{ $label }}</button>
                    @endforeach
                </form>
            </details>
        </section>
    @endif

    <section class="section border-b-0">
        <a href="tel:+{{ $store->whatsapp_number }}" class="btn btn-secondary"><x-icon name="phone" :size="18" /> Appeler la boutique</a>
    </section>
</x-layouts.shop>
