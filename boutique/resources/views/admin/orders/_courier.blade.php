{{-- Fiche course : confier la commande à un livreur, puis suivre ce qu'il répond. --}}
@php
    $when = fn ($date) => $date->timezone('Africa/Conakry')->format('d/m à H:i');
    $amount = $order->amountToCollect();
    $issue = $order->courier_issue;
@endphp
@if ($order->canBeDelivered() || $order->delivered_at)
    <section class="section">
        <h2 class="section-title">Livreur</h2>
        @if ($order->delivered_at)
            <p class="rounded-md bg-success-soft p-3 text-on-success-soft"><strong>Livrée par le livreur</strong> le {{ $when($order->delivered_at) }}.
                @if ($amount) Il doit vous remettre {{ gnf($amount) }}.@endif</p>
            @if ($amount && ! $order->isCancelled())
                <form method="POST" action="{{ route('admin.orders.statuses', $order->id) }}" class="mt-3">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="completed">
                    <input type="hidden" name="payment_status" value="paid">
                    <input type="hidden" name="fulfillment_status" value="fulfilled">
                    <button class="btn btn-primary" type="submit">J'ai reçu l'argent : terminer</button>
                </form>
            @endif
        @else
            @if ($issue)
                <div class="mb-3 rounded-md bg-danger-soft p-3 text-on-danger-soft" role="status">
                    <p class="font-semibold">{{ \App\Models\Order::COURIER_ISSUES[$issue] }}</p>
                    <p class="text-sm">Signalé par le livreur le {{ $when($order->courier_issue_at) }}.</p>
                </div>
                @if ($issue === 'refused' && ! $currentMember && $order->customer && ! $order->customer->cash_on_delivery_blocked)
                    <form method="POST" action="{{ route('admin.customers.cod', $order->customer->id) }}" class="mb-3">
                        @csrf
                        <button class="btn btn-danger" type="submit">La prochaine fois, ce client paie d'abord</button>
                    </form>
                @endif
            @elseif ($order->courier_link_at)
                <p class="mb-3 rounded-md bg-accent-soft p-3 text-sm text-accent-strong">Fiche préparée le {{ $when($order->courier_link_at) }}. Vous serez prévenu quand le livreur touche « J'ai livré ».</p>
            @endif
            @if ($amount === null)
                <p class="mb-3 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">Le paiement n'est pas encore confirmé. Vérifiez-le et marquez « Payée » avant d'envoyer le livreur.</p>
            @endif
            <form method="POST" action="{{ route('admin.orders.courier', $order->id) }}" target="_blank" rel="noopener">
                @csrf
                <button class="btn {{ $order->courier_link_at || $amount === null ? 'btn-secondary' : 'btn-primary' }}" type="submit"><x-icon name="truck" :size="18" /> {{ $order->courier_link_at ? 'Renvoyer la fiche au livreur' : 'Envoyer la course au livreur' }}</button>
                @if ($order->courier_link_at)
                    <button class="mt-1 inline-flex min-h-tap items-center text-sm font-semibold text-accent" type="submit" name="new" value="1">Changer de livreur (nouveau lien) →</button>
                @endif
            </form>
            <p class="mt-2 text-sm text-text-muted">WhatsApp s'ouvre avec l'adresse, le numéro du client et {{ $amount ? 'les '.gnf($amount).' à encaisser' : 'l\'état du paiement' }}. La commande passe « En livraison ».</p>
        @endif
    </section>
@endif
