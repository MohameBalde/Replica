{{-- Jour et heure de livraison (ou de retrait) : choisis par le client, ou fixés ici par le commerçant. --}}
@php $noun = $order->address ? 'livraison' : 'retrait'; @endphp
@if ($order->deliver_on)
    <p class="mt-2 flex flex-wrap items-center gap-2 font-semibold"><span class="font-normal text-text-muted">Pour :</span> {{ $order->deliveryTime() }}
        @if ($order->isLate())<span class="badge badge-danger">En retard</span>@endif</p>
@endif
@if ($order->canBeScheduled())
    <details @if ($errors->has('deliver_on')) open @endif>
        <summary class="inline-flex min-h-tap cursor-pointer items-center text-sm font-semibold text-accent">{{ $order->deliver_on ? 'Changer le jour ou l\'heure' : 'Fixer le jour '.($order->address ? 'de livraison' : 'du retrait') }} ▾</summary>
        <form method="POST" action="{{ route('admin.orders.schedule', $order->id) }}" class="rounded-md bg-surface p-3" novalidate>
            @csrf @method('PATCH')
            @include('admin.orders._schedule_fields')
            <button class="btn btn-primary" type="submit">Enregistrer</button>
            @if ($order->deliver_on)
                <button class="mt-1 inline-flex min-h-tap items-center text-sm text-text-muted underline" type="submit" name="clear" value="1">Retirer le jour et l'heure</button>
            @endif
        </form>
    </details>
@endif
