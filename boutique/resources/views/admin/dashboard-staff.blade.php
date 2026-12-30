{{-- Accueil d'un employé : ce qu'il y a à faire, sans les chiffres de vente. --}}
@php $nothingToDo = ! $todo['to_verify'] && ! $todo['pending'] && ! $todo['pending_no_wa'] && ! $todo['cod_count'] && ! $todo['due_today'] && $lowStock->isEmpty(); @endphp
<x-layouts.admin title="Accueil">
    @unless ($store->is_open)
        <p class="mx-4 mt-3 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft">La boutique est fermée : les clients ne peuvent pas commander. Seul le patron peut la rouvrir.</p>
    @endunless
    <x-push-alerts />
    <section class="section">
        <h2 class="section-title">À faire maintenant</h2>
        @if ($nothingToDo)
            <p class="flex items-center gap-3 rounded-md bg-success-soft p-3 text-sm text-on-success-soft"><x-icon name="check" :size="20" class="shrink-0" /> Rien d'urgent : aucune commande en attente, aucun paiement à vérifier.</p>
        @else
            <ul class="space-y-2">
                @foreach ([
                    [$todo['to_verify'], ['paiement' => 'confirming'], 'paiement à vérifier', 'paiements à vérifier', 'Le client a envoyé une capture. Demandez au patron si l\'argent est arrivé avant de marquer « Payée ».', 'bg-warning-soft text-on-warning-soft'],
                    [$todo['due_today'], ['paiement' => 'livrer'], 'commande à livrer aujourd\'hui', 'commandes à livrer aujourd\'hui', 'Promises pour aujourd\'hui, ou en retard.', 'bg-warning-soft text-on-warning-soft'],
                    [$todo['pending_no_wa'], ['paiement' => 'relancer'], 'client à relancer', 'clients à relancer', 'Commande enregistrée, mais jamais envoyée sur WhatsApp.', 'bg-warning-soft text-on-warning-soft'],
                    [$todo['pending'], ['statut' => 'pending'], 'commande en attente', 'commandes en attente', 'À confirmer avec le client sur WhatsApp.', 'bg-accent-soft/50'],
                    [$todo['cod_count'], ['paiement' => 'cod'], 'commande à encaisser à la livraison', 'commandes à encaisser à la livraison', 'Marquez « Payée » quand l\'argent est reçu.', 'bg-surface'],
                ] as [$n, $query, $one, $many, $hint, $tone])
                    @continue (! $n)
                    <li>
                        <a href="{{ route('admin.orders.index', $query) }}" class="flex min-h-tap items-center gap-3 rounded-md px-3 py-2.5 {{ $tone }}">
                            <span class="w-9 shrink-0 text-center text-xl font-bold tabular-nums">{{ $n }}</span>
                            <span class="min-w-0 flex-1"><span class="block font-semibold">{{ $n > 1 ? $many : $one }}</span><span class="block text-sm">{{ $hint }}</span></span>
                            <span aria-hidden="true">→</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @include('admin._dashboard_low_stock')
        @endif
        <a href="{{ route('admin.orders.create') }}" class="btn btn-primary mt-4"><x-icon name="plus" :size="18" /> Nouvelle commande</a>
    </section>
    @if ($recentOrders->isNotEmpty())
        <section class="section border-b-0 px-0">
            <h2 class="section-title px-4">Dernières commandes</h2>
            <ul class="divide-y divide-border border-y border-border">@foreach ($recentOrders as $order)@include('admin.orders._row')@endforeach</ul>
            <a href="{{ route('admin.orders.index') }}" class="flex min-h-tap items-center px-4 text-sm font-semibold text-accent">Toutes les commandes →</a>
        </section>
    @endif
</x-layouts.admin>
