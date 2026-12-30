{{-- Un employé ouvre une page du patron, ou la formule Pro de la boutique est terminée. --}}
<x-layouts.admin :title="$paused ? 'Accès en pause' : 'Page réservée'" :nav="! $paused">
    <section class="section border-b-0 text-center">
        <span class="mx-auto grid size-14 place-items-center rounded-pill bg-surface text-text-muted"><x-icon name="lock" :size="24" /></span>
        @if ($paused)
            <p class="mt-4 text-lg font-semibold">Votre accès à {{ $currentStore->name }} est en pause.</p>
            <p class="mt-2 text-text-muted">La formule de la boutique est terminée. Prévenez votre patron : votre accès revient dès qu'elle est renouvelée.</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-6">@csrf<button class="btn btn-secondary" type="submit">Se déconnecter</button></form>
            <form method="POST" action="{{ route('admin.me.leave') }}" class="mt-2" onsubmit="return confirm(@js('Quitter la boutique '.$currentStore->name.' ? Il faudra une nouvelle invitation pour revenir.'))">@csrf<button class="btn btn-ghost w-full" type="submit">Je ne travaille plus ici</button></form>
        @else
            <p class="mt-4 text-lg font-semibold">Cette page est réservée au patron.</p>
            <p class="mt-2 text-text-muted">Si vous en avez besoin pour votre travail, demandez-lui.</p>
            <a href="{{ route('admin.home') }}" class="btn btn-primary mt-6">Retour à l'accueil</a>
        @endif
    </section>
</x-layouts.admin>
