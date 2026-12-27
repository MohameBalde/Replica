@props(['store'])
{{-- Logo de la boutique, ou l'initiale de son nom. La taille (size-…) vient de l'appelant. Décoratif : le nom est toujours écrit à côté. --}}
@if ($store->logoUrl())
    <img src="{{ $store->logoUrl() }}" alt="" width="320" height="320" {{ $attributes->class('shrink-0 rounded-lg border border-border bg-white object-contain') }}>
@else
    <span aria-hidden="true" {{ $attributes->class('grid shrink-0 place-items-center rounded-lg border border-accent-soft bg-accent-soft font-bold text-accent-strong') }}>{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span>
@endif
