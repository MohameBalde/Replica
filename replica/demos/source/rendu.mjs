// rendu.mjs <vidéo> <sortie.mp4|dossier d'images> <part>/<parts> [images,séparées]
import { chromium } from '/opt/node22/lib/node_modules/playwright/index.mjs';
import http from 'http'; import { readFile, writeFile } from 'fs/promises'; import { spawn } from 'child_process'; import path from 'path';
const [,, who, out, part, list] = process.argv, [i, n] = part.split('/').map(Number), root = import.meta.dirname;
const ty = { '.js': 'text/javascript', '.html': 'text/html', '.json': 'application/json', '.jpg': 'image/jpeg', '.png': 'image/png' };
const srv = http.createServer(async (q, r) => { try { const f = path.join(root, decodeURIComponent(q.url.split('?')[0])); const b = await readFile(f); r.setHeader('content-type', ty[path.extname(f)] ?? 'application/octet-stream'); r.end(b); } catch { r.statusCode = 404; r.end(); } }).listen(0, '127.0.0.1'); await new Promise(o => srv.once('listening', o));
const b = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'] }); const p = await b.newPage({ viewport: { width: 1080, height: 1920 } }); p.on('pageerror', e => { console.log('ERREUR', e.message); }); p.on('console', m => m.type() === 'error' && console.log(m.text()));
await p.goto(`http://127.0.0.1:${srv.address().port}/scene3d.html?v=${who}`); await p.waitForFunction('window.ready', null, { timeout: 60000 }); const N = Math.round(await p.evaluate('total') * 30);
const shot = async f => Buffer.from(await p.evaluate(async f => { await frame(f); return document.getElementById('g').toDataURL('image/jpeg', .94).slice(23); }, f), 'base64');
const t = Date.now(); let c = 0;
if (list) for (const s of list.split(',')) { await writeFile(`${out}/${who}-${s}.jpg`, await shot(Math.round(+s * 30))); c++; }
else { const a = Math.floor(N * (i - 1) / n), z = Math.floor(N * i / n); const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', '30', '-c:v', 'mjpeg', '-i', '-', '-c:v', 'libx264', '-threads', '1', '-preset', 'veryfast', '-crf', '14', '-pix_fmt', 'yuv420p', out], { stdio: ['pipe', 'inherit', 'inherit'] });
  for (let f = a; f < z; f++) { if (!ff.stdin.write(await shot(f))) await new Promise(o => ff.stdin.once('drain', o)); c++; } ff.stdin.end(); await new Promise(o => ff.once('close', o)); }
console.log(who, part, c, 'images', ((Date.now() - t) / c).toFixed(0), 'ms/image'); await b.close(); srv.close();
