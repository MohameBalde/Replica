<nav class="flex gap-5 overflow-x-auto border-b border-border px-4" aria-label="Réglages">
    @foreach ([['admin.settings.store', 'admin.settings.*', 'Boutique'], ['admin.checkout.edit', 'admin.checkout.*', 'Commande'], ['admin.delivery.index', 'admin.delivery.*', 'Livraison'], ['admin.payments.edit', 'admin.payments.*', 'Paiements'], ['admin.promos.index', 'admin.promos.*', 'Promos'], ['admin.staff.index', 'admin.staff.*', 'Employés'], ['admin.subscription', 'admin.subscription', 'Abonnement']] as [$route, $pattern, $label])
        @php $on = request()->routeIs($pattern); @endphp
        <a href="{{ route($route) }}" @if ($on) aria-current="page" @endif
           class="whitespace-nowrap py-3 text-sm font-semibold {{ $on ? 'text-accent shadow-[inset_0_-2px_0_var(--color-accent)]' : 'text-text-muted' }}">{{ $label }}</a>
    @endforeach
</nav>
{{-- Sur téléphone, l'onglet ouvert peut être hors de l'écran : on le ramène, sans faire défiler la page. --}}
<script>{ const on = document.currentScript.previousElementSibling.querySelector('[aria-current]'); if (on) on.parentNode.scrollLeft = on.offsetLeft + on.offsetWidth / 2 - on.parentNode.clientWidth / 2 }</script>
