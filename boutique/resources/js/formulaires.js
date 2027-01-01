/*
 * Photos et formulaires, sur des téléphones simples et une connexion lente :
 * - une photo est allégée sur le téléphone avant l'envoi (4 Mo -> 300 Ko) ;
 * - une erreur de saisie ou une coupure ne vide jamais le formulaire.
 * Sans JavaScript, chaque formulaire s'envoie normalement.
 */

const SIDE = 1600;
const HEIC = 'Cette photo est au format HEIC. Dans les réglages de votre appareil photo, choisissez « JPG », ou envoyez une capture d\'écran de la photo.';

/** Ouvre une photo avec la bonne orientation, même sur un ancien navigateur. */
const decode = async (blob) => {
    try {
        return await createImageBitmap(blob, { imageOrientation: 'from-image' });
    } catch {
        const image = new Image();
        image.src = URL.createObjectURL(blob);
        try { await image.decode(); } finally { URL.revokeObjectURL(image.src); }
        return image;
    }
};

/** Photo réduite en JPEG. Lève un texte à montrer si le téléphone ne sait pas la lire et qu'elle est trop lourde. */
export const shrink = async (file, { side = SIDE, always = false } = {}) => {
    let image;
    try {
        image = await decode(file);
    } catch {
        if (/hei[cf]/i.test(file.type + file.name)) throw HEIC;
        // Trop grande pour la mémoire du téléphone : le serveur essaiera, s'il peut la recevoir.
        if (/^image\/(jpeg|png|webp)$/.test(file.type) && file.size <= 8 * 1024 * 1024) return file;
        throw /^image\//.test(file.type) ? 'Cette photo est trop lourde ou illisible. Envoyez-en une capture d\'écran.' : 'Ce fichier n\'est pas une photo.';
    }
    const w = image.width || image.naturalWidth, h = image.height || image.naturalHeight, ratio = Math.min(1, side / Math.max(w, h));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(w * ratio)), height: Math.max(1, Math.round(h * ratio)) });
    const paint = canvas.getContext('2d');
    paint.fillStyle = '#fff';
    paint.fillRect(0, 0, canvas.width, canvas.height);
    paint.drawImage(image, 0, 0, canvas.width, canvas.height);
    image.close?.();
    const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));
    canvas.width = canvas.height = 0; // rend la mémoire tout de suite (Safari la garde longtemps)
    if (!blob || (!always && ratio === 1 && blob.size >= file.size && /^image\/(jpeg|png|webp)$/.test(file.type))) return file;
    return new File([blob], 'photo.jpg', { type: 'image/jpeg', lastModified: file.lastModified || Date.now() });
};

/** Envoi avec avancement : en 3G, le commerçant voit que ça marche. */
const send = (url, data, progress) => new Promise((done, fail) => {
    const request = new XMLHttpRequest();
    request.open('POST', url);
    request.setRequestHeader('Accept', 'application/json');
    request.setRequestHeader('X-Garder-Formulaire', '1');
    request.upload.onprogress = (e) => e.lengthComputable && progress(Math.round((e.loaded / e.total) * 100));
    request.onload = () => {
        let json = {};
        try { json = JSON.parse(request.responseText); } catch { /* page d'erreur du serveur */ }
        done({ status: request.status, json });
    };
    request.onerror = request.ontimeout = request.onabort = fail;
    request.timeout = 180000;
    request.send(data);
});

/** La page est restée ouverte longtemps : on reprend un jeton neuf sans perdre la saisie. */
const freshToken = async () => {
    const page = new DOMParser().parseFromString(await (await fetch(location.href, { headers: { Accept: 'text/html' } })).text(), 'text/html');
    return page.querySelector('form[data-garder] input[name=_token]')?.value;
};

const go = (url) => {
    const [next, here] = [new URL(url, location.href), new URL(location.href)];
    if (next.pathname + next.search === here.pathname + here.search) {
        history.replaceState(null, '', next);
        location.reload();
    } else {
        location.replace(next);
    }
};

/**
 * Formulaire qui ne perd rien. `collect` ajoute des données (photos…), `clear` vide ce que reset() ne vide pas.
 * Après un succès, la page du formulaire quitte l'historique : « Retour » ne ramène jamais un ancien formulaire rempli.
 */
export const keepForm = (form, { collect, clear } = {}) => {
    const buttons = [...form.querySelectorAll('[type=submit]')];
    const general = form.querySelector('[data-error="*"]');
    let sending = false;

    const show = (slot, message) => {
        if (!slot) return;
        slot.textContent = message;
        slot.hidden = !message;
    };
    const fieldOf = (name) => [form.elements[name], form.elements[name + '[]']].find((f) => f instanceof HTMLElement && f.type !== 'hidden');
    const mark = (field, wrong) => (field.closest('.input-group') ?? field).classList.toggle('is-invalid', wrong);
    const reset = () => {
        form.querySelectorAll('[data-error]').forEach((slot) => show(slot, ''));
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    };
    const showErrors = (errors) => {
        let first, focus;
        for (const [key, messages] of Object.entries(errors)) {
            const name = key.split('.')[0], slot = form.querySelector(`[data-error="${name}"]`) ?? general, field = fieldOf(name);
            if (slot?.hidden) show(slot, messages[0]);
            slot?.closest('details')?.setAttribute('open', '');
            if (field) mark(field, true);
            if (!first) [first, focus] = [slot, field];
        }
        first?.scrollIntoView({ block: 'center' });
        if (focus && focus.type !== 'file') focus.focus({ preventScroll: true });
    };

    form.addEventListener('input', (e) => {
        const name = e.target.name?.split('[')[0], slot = name && form.querySelector(`[data-error="${name}"]`);
        if (slot && !slot.hidden) { show(slot, ''); mark(e.target, false); }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        sending = true;
        const button = event.submitter ?? buttons[0], label = button.innerHTML;
        reset();
        buttons.forEach((b) => { b.disabled = true; });
        button.textContent = 'Un instant…';
        let leaving = false;
        try {
            const data = new FormData(form);
            if (button.name) data.append(button.name, button.value);
            await collect?.(data);
            const attempt = () => send(form.action, data, (pct) => { button.textContent = pct < 100 ? `Envoi… ${pct} %` : 'Enregistrement…'; });
            let answer = await attempt();
            if (answer.status === 419) {
                const token = await freshToken();
                if (token) { data.set('_token', token); answer = await attempt(); }
            }
            const { status, json } = answer;
            if (status === 200 && json.redirect) {
                leaving = true;
                clear?.();
                form.reset();
                go(json.redirect);
            } else if (status === 422 && json.errors) {
                showErrors(json.errors);
            } else {
                show(general, status === 401 || status === 419 ? 'Vous avez été déconnecté. Connectez-vous dans un autre onglet, puis touchez de nouveau le bouton : rien n\'est perdu ici.'
                    : status === 413 ? 'Photos trop lourdes. Retirez-en une, puis réessayez.'
                    : status === 429 ? 'Trop d\'essais à la suite. Attendez une minute : rien n\'est perdu.'
                    : 'Le site n\'a pas pu enregistrer. Réessayez dans un instant : rien n\'est perdu.');
                general?.scrollIntoView({ block: 'center' });
            }
        } catch (error) {
            show(general, typeof error === 'string' ? error : 'Pas de connexion. Vos textes et vos photos sont gardés : réessayez quand le réseau revient.');
            general?.scrollIntoView({ block: 'center' });
        } finally {
            // Aussi après un succès : si le navigateur garde la page en mémoire, elle revient utilisable.
            button.innerHTML = label;
            if (!leaving) buttons.forEach((b) => { b.disabled = false; });
            sending = false;
        }
    });
    addEventListener('pageshow', (e) => { if (e.persisted) buttons.forEach((b) => { b.disabled = false; }); });
};

/** Une seule photo (logo, couverture, capture de paiement) : allégée et montrée tout de suite. */
const singlePhoto = (input) => {
    const say = input.form.querySelector(`[data-error="${input.name}"]`), preview = document.getElementById(input.dataset.photo);
    let url;
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        if (say) say.hidden = true;
        try {
            const light = await shrink(file);
            if (input.files[0] !== file) return; // une autre photo a été choisie entre-temps
            if (light !== file && window.DataTransfer) {
                const transfer = new DataTransfer();
                transfer.items.add(light);
                input.files = transfer.files;
            }
            if (preview) {
                if (url) URL.revokeObjectURL(url);
                preview.src = url = URL.createObjectURL(light);
                preview.classList.remove('hidden');
            }
            const remove = input.form.elements['remove_' + input.name];
            if (remove) remove.checked = false;
        } catch (message) {
            input.value = '';
            if (say) { say.textContent = typeof message === 'string' ? message : 'Photo illisible. Essayez-en une autre.'; say.hidden = false; }
        }
    });
};

document.querySelectorAll('input[type=file][data-photo]').forEach(singlePhoto);
document.querySelectorAll('form[data-garder]:not([data-produit])').forEach((form) => keepForm(form));
