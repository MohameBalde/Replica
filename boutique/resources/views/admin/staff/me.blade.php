<x-layouts.admin title="Mon compte">
    <section class="section">
        <p class="text-lg font-semibold [overflow-wrap:anywhere]">{{ auth()->user()->name }}</p>
        <p class="text-text-muted">{{ phone_display(auth()->user()->phone) }}</p>
        <p class="mt-3">Vous travaillez sur la boutique <strong>{{ $currentStore->name }}</strong>.</p>
        <p class="mt-1 text-sm text-text-muted">{{ $member->can_edit_products ? 'Vous gérez les commandes, le stock, les produits et les prix.' : 'Vous gérez les commandes et le stock.' }} Vos actions sur les commandes sont enregistrées à votre nom.</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-5">
            @csrf
            <button class="btn btn-secondary" type="submit"><x-icon name="logout" :size="18" /> Se déconnecter</button>
        </form>
    </section>
    <section class="section border-b-0">
        <h2 class="section-title">Vous ne travaillez plus ici ?</h2>
        <p class="text-sm text-text-muted">{{ $member->created_account ? 'Votre accès et votre compte employé sont supprimés.' : 'Votre accès à cette boutique est retiré ; votre compte reste.' }} Les commandes que vous avez traitées restent dans la boutique.</p>
        <form method="POST" action="{{ route('admin.me.leave') }}" class="mt-3" onsubmit="return confirm(@js('Quitter la boutique '.$currentStore->name.' ? Il faudra une nouvelle invitation pour revenir.'))">
            @csrf
            <button class="btn btn-danger" type="submit">Quitter cette boutique</button>
        </form>
    </section>
</x-layouts.admin>
