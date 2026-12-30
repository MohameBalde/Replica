<x-layouts.admin title="Importer une liste" :back="route('admin.products.index')">
    <form method="POST" action="{{ route('admin.products.import.read') }}" enctype="multipart/form-data" class="p-4" novalidate
          onsubmit="this.querySelector('[type=submit]').disabled = true">
        @csrf
        <p class="mb-4 text-text-muted">Tous vos produits en une fois. Vous vérifiez la liste avant : rien n'est enregistré sans votre accord.</p>

        <div class="field">
            <label class="label" for="text">Collez votre liste</label>
            <textarea class="input font-mono text-sm @error('text') is-invalid @enderror" id="text" name="text" rows="7" maxlength="100000" aria-describedby="text-help"
                      placeholder="Baskets blanches ; 350 000 ; 12&#10;Sac en wax ; 180 000 ; 5&#10;Montre dorée - 95 000">{{ old('text') }}</textarea>
            @error('text')<p class="error">{{ $message }}</p>@enderror
            <p class="help" id="text-help">Une ligne par produit : nom ; prix ; stock. Le stock est facultatif.</p>
        </div>

        <p class="my-4 text-center text-sm font-semibold text-text-muted">ou</p>

        <div class="field">
            <label class="flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-border-input bg-surface p-4 text-center has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-focus">
                <x-icon name="list" />
                <span class="font-semibold">Choisir un fichier</span>
                <span class="max-w-full text-sm break-words text-text-muted" id="file-help">Excel (.xlsx) ou CSV, {{ \App\Support\ProductSheet::MAX_ROWS }} lignes au plus.</span>
                <input type="file" name="file" class="sr-only" aria-describedby="file-help"
                       accept=".xlsx,.csv,.txt,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                       onchange="if (this.files[0]) document.getElementById('file-help').textContent = this.files[0].name">
            </label>
            @error('file')<p class="error">{{ $message }}</p>@enderror
        </div>

        <button class="btn btn-primary btn-lg" type="submit">Vérifier ma liste</button>
    </form>

    <section class="border-t-8 border-surface p-4">
        <h2 class="section-title">Avec Excel</h2>
        <ul class="divide-y divide-border">
            <li><a href="{{ route('admin.products.template') }}" class="flex min-h-tap items-center gap-3 py-2">
                <x-icon name="download" class="shrink-0 text-accent" />
                <span><span class="block font-semibold text-accent">Télécharger le modèle</span><span class="block text-sm text-text-muted">Colonnes {{ implode(', ', \App\Support\ProductSheet::COLUMNS) }}.</span></span></a></li>
            @if ($count)
                <li><a href="{{ route('admin.products.export') }}" class="flex min-h-tap items-center gap-3 py-2">
                    <x-icon name="download" class="shrink-0 text-accent" />
                    <span><span class="block font-semibold text-accent">Télécharger mes {{ $count }} produit{{ $count > 1 ? 's' : '' }}</span><span class="block text-sm text-text-muted">Changez les prix dans le fichier, puis renvoyez-le ici.</span></span></a></li>
            @endif
        </ul>
        <h3 class="mt-4 font-semibold">Tailles et couleurs</h3>
        <p class="text-sm text-text-muted">Une ligne par taille, avec le même nom, et la taille dans la colonne « Choix ».</p>
        <h3 class="mt-3 font-semibold">Photos</h3>
        <p class="text-sm text-text-muted">Elles s'ajoutent après, dans la fiche de chaque produit.</p>
        @if ($max !== null)
            <p class="mt-4 rounded-md bg-surface px-3 py-2 text-sm">Votre formule permet {{ $max }} produits ; vous en avez {{ $count }}. <a class="font-semibold text-accent underline" href="{{ route('admin.subscription') }}">Voir les formules</a></p>
        @endif
    </section>
</x-layouts.admin>
