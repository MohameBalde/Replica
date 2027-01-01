/* Fiche produit : choix des photos avec aperçu, et aide de l'IA. */
import { keepForm, shrink } from './formulaires.js';

const el = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
};

const photoPicker = (box) => {
    const list = box.querySelector('[data-photo-list]'), input = box.querySelector('input[type=file]'), add = box.querySelector('[data-photo-add]');
    const say = box.querySelector('[data-photo-message]'), max = Number(box.dataset.max), changes = [];
    let photos = [...list.children].map((li) => ({ id: li.dataset.id, url: li.querySelector('img').src }));
    let queue = Promise.resolve(), waiting = 0;
    const before = photos.map((p) => p.id);

    const draw = () => {
        list.replaceChildren(...photos.map((photo, i) => {
            const remove = el('button', { type: 'button', className: 'absolute right-0 top-0 grid size-11 place-items-center', onclick: () => drop(photo) },
                el('span', { className: 'grid size-7 place-items-center rounded-pill bg-text text-lg leading-none text-white', textContent: '×' }));
            remove.setAttribute('aria-label', `Retirer la photo ${i + 1}`);
            const below = i === 0
                ? el('p', { className: 'flex min-h-tap items-center justify-center text-center text-xs font-bold text-accent', textContent: 'Photo principale' })
                : el('button', { type: 'button', className: 'min-h-tap w-full text-center text-xs font-semibold text-text-muted underline', textContent: 'Mettre en premier', onclick: () => first(photo) });
            return el('li', { className: 'relative' }, el('img', { src: photo.url, alt: `Photo ${i + 1}`, className: `aspect-square w-full rounded-md object-cover ${i === 0 ? 'outline-2 outline-accent' : ''}` }), remove, below);
        }), ...Array.from({ length: waiting }, () => el('li', { className: 'grid aspect-square place-items-center rounded-md bg-surface text-center text-xs text-text-muted', textContent: 'Préparation…' })));
        list.hidden = !list.children.length;
        add.hidden = photos.length + waiting >= max;
        changes.forEach((f) => f(photos));
    };
    const drop = (photo) => {
        photos = photos.filter((p) => p !== photo);
        if (photo.file) URL.revokeObjectURL(photo.url);
        say.textContent = '';
        draw();
    };
    const first = (photo) => {
        photos = [photo, ...photos.filter((p) => p !== photo)];
        say.textContent = 'C\'est maintenant la photo que vos clients voient en premier.';
        draw();
    };
    const take = (files) => {
        const problems = [];
        files.forEach((file) => {
            const mark = `${file.name}|${file.size}|${file.lastModified}`;
            if (photos.some((p) => p.mark === mark)) { problems.push('Cette photo est déjà dans la fiche.'); return; }
            if (photos.length + waiting >= max) { problems.push(`${max} photos au plus par produit.`); return; }
            waiting++;
            // Une à la fois : deux photos de 12 mégapixels ouvertes ensemble font planter un petit téléphone.
            queue = queue.then(async () => {
                try {
                    const light = await shrink(file);
                    photos.push({ file: light, url: URL.createObjectURL(light), mark });
                } catch (message) {
                    problems.push(typeof message === 'string' ? message : 'Photo illisible. Essayez-en une autre.');
                }
                waiting--;
                say.textContent = problems[0] ?? '';
                draw();
            });
        });
        say.textContent = problems[0] ?? '';
        draw();
    };

    input.addEventListener('change', () => {
        const files = [...input.files];
        input.value = ''; // la même photo peut être reprise, et rien ne reste attaché en cachette
        take(files);
    });
    if (input.files.length) { const files = [...input.files]; input.value = ''; take(files); } // choisies avant la fin du chargement
    draw();

    return {
        get photos() { return photos; },
        onChange: (f) => changes.push(f),
        ready: () => queue,
        fill: async (data) => {
            await queue;
            data.delete('photos[]');
            data.delete('remove_images[]');
            let n = 0;
            photos.forEach((p) => {
                if (p.file) { data.append('photos[]', p.file, 'photo.jpg'); data.append('order[]', `new:${n++}`); } else data.append('order[]', `id:${p.id}`);
            });
            before.filter((id) => !photos.some((p) => p.id === id)).forEach((id) => data.append('remove_images[]', id));
        },
        clear: () => { photos = []; say.textContent = ''; draw(); },
    };
};

/** « Remplir ma fiche avec l'IA » : propose, le commerçant garde la main. */
const assistant = (box, form, picker) => {
    const part = (name) => box.querySelector(`[data-ai="${name}"]`), button = part('go'), say = part('message');
    const field = (name) => form.elements[name];
    const written = {}; // ce que l'IA a écrit : remplaçable sans demander
    let typed = null; // textes du commerçant avant la dernière réponse, pour « Annuler »
    let used = ''; // photo principale déjà lue
    const own = (name) => { const v = field(name).value.trim(); return v && v !== written[name] ? v : ''; };

    const hint = () => {
        const main = picker.photos[0]?.url ?? '';
        button.textContent = used && main === used ? 'Écrire une autre version' : 'Remplir ma fiche avec l\'IA';
        button.classList.toggle('btn-primary', !(used && main === used));
        button.classList.toggle('btn-secondary', Boolean(used && main === used));
        if (!main) say.textContent = 'Ajoutez d\'abord une photo, juste au-dessus.';
        else if (used && main !== used) say.textContent = 'La photo principale a changé. Relancez l\'IA pour mettre les textes à jour.';
        else if (!used) say.textContent = '';
    };
    picker.onChange(hint);

    const put = (name, text) => { field(name).value = written[name] = text; field(name).dispatchEvent(new Event('input', { bubbles: true })); };
    const missing = (items) => part('missing').replaceChildren(...items.map((item) => el('button', {
        type: 'button', className: 'inline-flex min-h-tap items-center rounded-pill border border-border-input bg-bg px-3 text-sm font-semibold', textContent: '+ ' + item,
        onclick: (e) => {
            const d = field('description');
            d.value = `${d.value.trimEnd()}\n${item} : `.trimStart();
            e.target.remove();
            part('missing-box').hidden = !part('missing').children.length;
            d.focus();
            d.setSelectionRange(d.value.length, d.value.length);
        },
    })));

    button.addEventListener('click', async () => {
        await picker.ready();
        if (!picker.photos.length) { say.textContent = 'Ajoutez d\'abord une photo, juste au-dessus.'; return; }
        const main = picker.photos[0].url, again = used === main && written.description;
        button.disabled = true;
        say.textContent = 'L\'IA regarde vos photos… Environ 10 secondes.';
        try {
            const data = new FormData();
            data.append('_token', form.elements._token.value);
            for (const p of picker.photos.slice(0, Number(box.dataset.max))) {
                data.append('photos[]', await shrink(p.file ?? await (await fetch(p.url)).blob(), { side: 1024, always: true }), 'photo.jpg');
            }
            ['name', 'category', 'description'].forEach((name) => { if (own(name)) data.append(name, own(name)); });
            if (again) data.append('previous', `${written.name ?? ''}\n${written.description}`);
            const answer = await fetch(box.dataset.url, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const json = await answer.json().catch(() => ({}));
            if (!answer.ok) throw json.errors ? Object.values(json.errors)[0][0] : answer.status === 429 ? 'Trop de demandes à la suite. Réessayez dans une minute.' : json.message;

            typed = own('description') || null;
            // Le nom et la catégorie tapés par le commerçant restent ; le nom proposé attend un geste.
            const keep = own('name');
            if (!keep) put('name', json.name);
            part('name-box').hidden = !keep || keep.toLowerCase() === json.name.toLowerCase();
            part('name').textContent = json.name;
            if (!own('category') && json.category) put('category', json.category);
            put('description', json.description);
            part('undo').hidden = !typed;
            field('share_text').value = json.status;
            missing(json.missing);
            part('missing-box').hidden = !json.missing.length;
            part('more').hidden = false;
            used = main;
            hint();
            say.textContent = `C'est écrit plus bas : relisez et corrigez avant d'enregistrer. Il vous reste ${json.remaining} fiche${json.remaining > 1 ? 's' : ''} ce mois-ci.`;
        } catch (error) {
            say.textContent = typeof error === 'string' && error ? error : 'Pas de réponse. Vérifiez votre connexion, puis réessayez.';
        } finally { button.disabled = false; }
    });
    part('use-name').addEventListener('click', () => { put('name', part('name').textContent); part('name-box').hidden = true; });
    part('undo').addEventListener('click', () => { field('description').value = typed; delete written.description; part('undo').hidden = true; say.textContent = 'Votre description est revenue.'; });
    box.hidden = false;
    hint();
};

const form = document.querySelector('form[data-produit]');
if (form) {
    const picker = photoPicker(form.querySelector('[data-photos]')), ai = form.querySelector('[data-ai-box]');
    keepForm(form, { collect: picker.fill, clear: picker.clear });
    if (ai) assistant(ai, form, picker);
}

/** « Partager ce produit » après l'ajout : la photo, le texte et le lien partent ensemble vers WhatsApp. */
const share = document.querySelector('[data-partager]');
if (share) {
    const text = () => `${document.getElementById(share.dataset.partager).value.trim()}\n${share.dataset.link}`;
    // Photo prête avant l'appui : le partage doit partir au moment du geste. En JPEG : WhatsApp prend un WebP pour un autocollant.
    let file = null;
    if (share.dataset.photo && navigator.canShare) {
        fetch(share.dataset.photo).then((r) => r.blob()).then((b) => shrink(b, { always: true })).then((f) => { file = f; }).catch(() => {});
    }
    share.addEventListener('click', (event) => {
        share.href = `https://wa.me/?text=${encodeURIComponent(text())}`;
        const data = file && navigator.canShare({ files: [file] }) ? { files: [file], text: text() } : null;
        if (!data) return; // le lien ouvre WhatsApp avec le texte
        event.preventDefault();
        navigator.share(data).catch((e) => { if (e.name !== 'AbortError') open(share.href, '_blank'); });
    });
}
