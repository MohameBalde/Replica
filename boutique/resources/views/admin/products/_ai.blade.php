{{-- « Remplir ma fiche avec l'IA » (formule Pro), voir resources/js/produit.js. Sans JavaScript ou sans IA, le formulaire marche comme avant. --}}
@if (\App\Support\AiSettings::enabled())
    @if ($currentStore->canUseAi())
        <section class="card mb-4 bg-accent-soft p-4" data-ai-box data-url="{{ route('admin.products.ai') }}" data-max="{{ \App\Services\ProductWriter::MAX_PHOTOS }}" hidden>
            <h2 class="flex items-center gap-2 font-semibold"><x-icon name="sparkles" :size="20" class="text-accent" /> Gagnez du temps avec l'IA</h2>
            <p class="mt-1 text-sm text-text-muted">Elle regarde vos photos (les {{ \App\Services\ProductWriter::MAX_PHOTOS }} premières) et propose le nom, la catégorie, la description et un texte à partager. Écrivez d'abord ce que vous savez du produit : elle s'en sert.</p>
            <button type="button" class="btn btn-primary mt-3" data-ai="go">Remplir ma fiche avec l'IA</button>
            <p class="mt-2 text-sm" data-ai="message" role="status"></p>
            <div data-ai="more" hidden>
                <div class="mt-3 flex items-center gap-3 rounded-md bg-bg p-3" data-ai="name-box" hidden>
                    <p class="min-w-0 flex-1 text-sm"><span class="block text-text-muted">Nom proposé</span><span class="font-semibold" data-ai="name"></span></p>
                    <button type="button" class="btn btn-secondary w-auto shrink-0" data-ai="use-name">Utiliser</button>
                </div>
                <button type="button" class="mt-2 inline-flex min-h-tap items-center text-sm font-semibold text-accent" data-ai="undo" hidden>Annuler : remettre ma description</button>
                <div class="mt-3" data-ai="missing-box" hidden>
                    <p class="text-sm font-semibold">Vos clients demanderont aussi :</p>
                    <p class="mb-2 text-sm text-text-muted">Touchez pour l'ajouter à la description, puis complétez.</p>
                    <div class="flex flex-wrap gap-2" data-ai="missing"></div>
                </div>
                @unless ($editing)
                    <label class="label mt-4" for="share_text">Texte à partager sur WhatsApp</label>
                    <textarea class="input" id="share_text" name="share_text" rows="3" maxlength="300"></textarea>
                    <p class="help">Après l'enregistrement, un bouton le partage avec la photo et le lien.</p>
                @else
                    <label class="label mt-4" for="share_text">Texte pour votre statut WhatsApp</label>
                    <textarea class="input" id="share_text" name="share_text" rows="3"></textarea>
                    <p class="help">Copiez-le maintenant : il n'est pas gardé avec le produit.</p>
                @endunless
            </div>
        </section>
    @elseif (! $currentMember)
        <a href="{{ route('admin.subscription') }}" class="card mb-4 flex items-center gap-3 p-4">
            <x-icon name="sparkles" :size="20" class="shrink-0 text-accent" />
            <span class="flex-1"><span class="block font-semibold">Remplir ma fiche avec l'IA</span>
                <span class="text-sm text-text-muted">Vos photos suffisent : nom, description et texte à partager. Compris dans la formule Pro.</span></span>
            <span class="text-accent" aria-hidden="true">→</span>
        </a>
    @endif
@endif
