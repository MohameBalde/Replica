// Tournage des vrais écrans : chaque geste (défiler, écrire, appuyer) est filmé image par image à 30 images/s.
import { chromium } from '/opt/node22/lib/node_modules/playwright/index.mjs';
import { mkdirSync, rmSync, writeFileSync } from 'fs';
export const FPS = 30, B = 'http://wanllan.com';
const ease = t => t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
export const open = () => chromium.launch({ args: ['--lang=fr-FR', '--host-resolver-rules=MAP wanllan.com 127.0.0.1:8140'] });
export async function device(browser, h, state) {
  const c = await browser.newContext({ viewport: { width: 390, height: h }, deviceScaleFactor: 2, locale: 'fr-FR', timezoneId: 'Africa/Conakry', storageState: state, hasTouch: true });
  const p = await c.newPage(); p.setDefaultTimeout(9000); p.on('pageerror', e => console.log('ERREUR', e.message));
  // Rien qui n'existe pas sur un vrai téléphone : l'avis « alertes indisponibles » vient du navigateur de tournage.
  await p.addInitScript(() => addEventListener('DOMContentLoaded', () => { const s = document.createElement('style'); s.textContent = '*{caret-color:transparent!important;scrollbar-width:none} [data-push],[data-install]{display:none!important}'; document.head.append(s);
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); while (w.nextNode()) if (w.currentNode.data.includes('http://wanllan')) w.currentNode.data = w.currentNode.data.replaceAll('http://wanllan', 'https://wanllan');
    // Le navigateur de tournage n'a pas de traduction : un téléphone réglé en français écrit ceci.
    for (const f of document.querySelectorAll('input[type=file]')) { const d = document.createElement('div'); d.className = f.className; d.style.cssText = 'display:flex;align-items:center;gap:10px'; d.innerHTML = '<span style="border:1px solid #6b7280;border-radius:8px;padding:9px 12px;font-weight:600;font-size:14px;background:#fff">Choisir un fichier</span><span style="font-size:14px">Aucun fichier choisi</span>'; f.style.display = 'none'; f.after(d); f.addEventListener('change', () => { if (f.files[0]) d.lastChild.textContent = f.files[0].name; }); } }));
  return p;
}
export async function login(browser, phone) {
  const p = await device(browser, 800); await p.goto(B + '/connexion'); await p.fill('[name=phone]', phone); await p.fill('[name=password]', 'password');
  await Promise.all([p.waitForNavigation(), p.click('main button[type=submit]')]); const s = await p.context().storageState(); await p.context().close(); return s;
}
export class Scene {
  constructor(page, dir, id, h) { this.p = page; this.id = id; this.h = h; this.dir = `${dir}/${id}`; this.frames = []; this.taps = []; this.pops = []; this.cuts = []; this.n = 0; rmSync(this.dir, { recursive: true, force: true }); mkdirSync(this.dir, { recursive: true }); }
  get t() { return this.frames.reduce((a, f) => a + f[1], 0) / FPS; }
  loc(l) { return typeof l === 'string' ? this.p.locator(l).first() : l; }
  async shot(n = 1) { const f = String(this.n++).padStart(4, '0') + '.jpg'; await this.p.screenshot({ path: `${this.dir}/${f}`, type: 'jpeg', quality: 93 }); this.frames.push([f, n]); }
  async hold(s) { await this.shot(Math.max(1, Math.round(s * FPS))); }
  async goto(u, kind = null) { await this.p.goto(u.startsWith('http') ? u : B + u, { waitUntil: 'networkidle' }); await this.p.evaluate(() => document.fonts.ready); if (kind) this.cuts.push({ t: this.t, kind }); }
  async scroll(target, s = .9, at = .42) {
    const to = await (typeof target === 'number' ? target : this.loc(target).evaluate((e, [at, h]) => { const r = e.getBoundingClientRect(); return scrollY + r.top + r.height / 2 - h * at; }, [at, this.h]));
    const [from, max] = await this.p.evaluate(() => [scrollY, document.documentElement.scrollHeight - innerHeight]); const end = Math.max(0, Math.min(max, to));
    if (Math.abs(end - from) < 4) return; const n = Math.round(s * FPS);
    for (let i = 1; i <= n; i++) { await this.p.evaluate(y => scrollTo({ top: y, behavior: 'instant' }), from + (end - from) * ease(i / n)); await this.shot(); }
  }
  async box(l) { const b = await this.loc(l).boundingBox(); return { x: b.x / 390, y: b.y / this.h, w: b.width / 390, h: b.height / this.h }; }
  async type(l, text, s = 1) { // au rythme d'une vraie saisie
    const e = this.loc(l), chars = [...text], per = Math.max(1, Math.round(s * FPS / chars.length)); await e.focus();
    let step = Math.max(1, Math.ceil(chars.length / (s * FPS))); for (let i = step; ; i += step) { const v = chars.slice(0, i).join(''); await e.evaluate((x, v) => { x.value = v; x.dispatchEvent(new Event('input', { bubbles: true })); }, v); await this.shot(per); if (i >= chars.length) break; }
  }
  async tap(l, { nav = false, wait = .55, after = .35, act = null } = {}) {
    const b = await this.box(l); this.taps.push({ t: this.t + wait - .38, x: b.x + b.w / 2, y: b.y + b.h / 2 }); await this.hold(wait);
    const go = act ?? (() => this.loc(l).evaluate(e => e.click()));
    if (nav) { await Promise.all([this.p.waitForNavigation({ waitUntil: 'networkidle' }), go()]); await this.p.evaluate(() => document.fonts.ready); this.cuts.push({ t: this.t, kind: 'push' }); } else { await go(); await this.p.waitForTimeout(260); }
    await this.hold(after);
  }
  /** Un morceau d'écran qui sort du téléphone en relief. */
  async pop(l, dur = 1.8, pad = 6, r = 13) {
    const bb = await this.loc(l).boundingBox(), f = `pop${this.pops.length}.png`; const c = { x: Math.max(0, bb.x - pad), y: Math.max(0, bb.y - pad), width: Math.min(390, bb.width + 2 * pad), height: bb.height + 2 * pad }; c.width = Math.min(c.width, 390 - c.x); c.height = Math.min(c.height, this.h - c.y);
    await this.p.screenshot({ path: `${this.dir}/${f}`, clip: c, type: 'png' }); this.pops.push({ t: this.t, dur, r: r / 390, img: f, x: c.x / 390, y: c.y / this.h, w: c.width / 390, h: c.height / this.h }); await this.hold(dur);
  }
  save() { const o = { id: this.id, h: this.h, dur: this.t, frames: this.frames, taps: this.taps, pops: this.pops, cuts: this.cuts }; writeFileSync(`${this.dir}/scene.json`, JSON.stringify(o)); console.log(this.id, o.dur.toFixed(1), 's', this.n, 'images'); return o; }
}
