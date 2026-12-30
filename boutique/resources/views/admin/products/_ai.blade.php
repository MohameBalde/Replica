{{-- « Écrire ma fiche avec l'IA » (formule Pro). Sans JavaScript ou sans IA, le formulaire marche comme avant. --}}
@php $aiStore = $currentStore; @endphp
@if (\App\Support\AiSettings::enabled())
    @if ($aiStore->canUseAi())
        <section class="card mb-4 bg-accent-soft p-4" id="ai" data-url="{{ route('admin.products.ai') }}" @if ($editing && $photoCount) data-product="{{ $product->id }}" @endif hidden>
            <h2 class="flex items-center gap-2 font-semibold"><x-icon name="sparkles" :size="20" class="text-accent" /> Écrire ma fiche avec l'IA</h2>
            <p class="mt-1 text-sm text-text-muted">À partir de la photo : un nom, une description et un texte pour votre statut. Vous relisez, puis vous enregistrez.</p>
            <button type="button" class="btn btn-secondary mt-3" id="ai-go">Écrire à partir de la photo</button>
            <p class="mt-2 text-sm" id="ai-message" role="status"></p>
            <div id="ai-more" hidden>
                <p class="mt-2 rounded-md bg-warning-soft p-3 text-sm text-on-warning-soft" id="ai-missing"></p>
                <label class="label mt-3" for="ai-status">Pour votre statut WhatsApp</label>
                <textarea class="input" id="ai-status" rows="3"></textarea>
                <button type="button" class="btn btn-secondary mt-2" id="ai-copy">Copier ce texte</button>
                <p class="help">Copiez-le maintenant : il n'est pas gardé avec le produit.</p>
            </div>
        </section>
        <script>
            {
                const $ = id => document.getElementById(id), box = $('ai'), go = $('ai-go'), say = $('ai-message');
                const written = {}; // textes venus de l'IA : on peut les remplacer sans demander
                box.hidden = false;
                // Photo réduite sur le téléphone avant l'envoi : 100 Ko au lieu de 4 Mo.
                const shrink = async file => {
                    try {
                        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
                        const ratio = Math.min(1, 1024 / Math.max(image.width, image.height));
                        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(image.width * ratio), height: Math.round(image.height * ratio) });
                        const paint = canvas.getContext('2d');
                        paint.fillStyle = '#fff'; paint.fillRect(0, 0, canvas.width, canvas.height);
                        paint.drawImage(image, 0, 0, canvas.width, canvas.height);
                        return await new Promise(done => canvas.toBlob(blob => done(blob || file), 'image/jpeg', .85));
                    } catch { return file; }
                };
                const fill = (id, text) => {
                    const field = $(id), old = field.value.trim();
                    // Un nom tapé par le commerçant reste ; pour une description, on demande.
                    if (old && old !== written[id] && (id === 'name' || !confirm('Remplacer votre description par celle de l\'IA ?'))) return false;
                    field.value = written[id] = text;
                    return true;
                };
                go.addEventListener('click', async () => {
                    const file = document.querySelector('input[name="photos[]"]')?.files[0];
                    if (!file && !box.dataset.product) { say.textContent = 'Choisissez d\'abord une photo du produit, juste au-dessus.'; return; }
                    go.disabled = true; $('ai-more').hidden = true; say.textContent = 'L\'IA regarde votre photo… Environ 10 secondes.';
                    const data = new FormData();
                    data.append('_token', document.querySelector('input[name=_token]').value);
                    file ? data.append('photo', await shrink(file), 'photo.jpg') : data.append('product', box.dataset.product);
                    ['name', 'category', 'description'].forEach(id => { if ($(id).value.trim() !== (written[id] ?? '')) data.append(id, $(id).value); });
                    try {
                        const answer = await fetch(box.dataset.url, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                        const json = await answer.json().catch(() => ({}));
                        if (!answer.ok) throw json.errors ? Object.values(json.errors)[0][0] : answer.status === 429 ? 'Trop de demandes à la suite. Réessayez dans une minute.' : json.message;
                        const changed = [fill('name', json.name), fill('description', json.description)].some(Boolean);
                        $('ai-status').value = json.status;
                        $('ai-missing').hidden = !json.missing.length;
                        $('ai-missing').textContent = 'À ajouter vous-même dans la description : ' + json.missing.join(', ') + '.';
                        $('ai-more').hidden = false;
                        say.textContent = `${changed ? 'C\'est écrit plus bas : relisez avant d\'enregistrer.' : 'Vos textes sont gardés.'} Il vous reste ${json.remaining} fiche${json.remaining > 1 ? 's' : ''} ce mois-ci.`;
                    } catch (error) {
                        say.textContent = typeof error === 'string' && error ? error : 'Pas de réponse. Vérifiez votre connexion, puis réessayez.';
                    } finally { go.disabled = false; go.textContent = 'Écrire une autre version'; }
                });
                $('ai-copy').addEventListener('click', event => {
                    const field = $('ai-status');
                    field.select();
                    (navigator.clipboard && isSecureContext ? navigator.clipboard.writeText(field.value) : Promise.resolve(document.execCommand('copy'))).then(() => { event.target.textContent = 'Copié ✓'; });
                });
            }
        </script>
    @elseif (! $currentMember)
        <a href="{{ route('admin.subscription') }}" class="card mb-4 flex items-center gap-3 p-4">
            <x-icon name="sparkles" :size="20" class="shrink-0 text-accent" />
            <span class="flex-1"><span class="block font-semibold">Écrire ma fiche avec l'IA</span>
                <span class="text-sm text-text-muted">La photo suffit : nom, description et texte pour votre statut. Compris dans la formule Pro.</span></span>
            <span class="text-accent" aria-hidden="true">→</span>
        </a>
    @endif
@endif
