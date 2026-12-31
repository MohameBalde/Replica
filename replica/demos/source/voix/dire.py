# dire.py <sortie> <part>/<parts> [graine] [scènes] : dit chaque phrase de textes.json avec la même voix, en plusieurs processus.
import sys, json, time, torch, soundfile as sf, os
from qwen_tts import Qwen3TTSModel
REF = ("Bonjour, et bienvenue ! Installez-vous, je vais tout vous montrer, tranquillement. "
       "Vous allez voir : en quelques minutes, votre boutique est prête, et vos clients peuvent déjà commander.")
out, part = sys.argv[1:3]; seed = int(sys.argv[3]) if len(sys.argv) > 3 else 11; only = sys.argv[4].split(',') if len(sys.argv) > 4 else None
i, n = map(int, part.split('/')); torch.set_num_threads(max(1, 4 // n)); os.makedirs(out, exist_ok=True)
L = [x for v in json.load(open('../video/textes.json')).values() for x in v if not only or x['id'] in only][i - 1::n]
m = Qwen3TTSModel.from_pretrained('Qwen/Qwen3-TTS-12Hz-1.7B-Base', device_map='cpu', dtype=torch.float32)
P = {v: m.create_voice_clone_prompt(ref_audio=f'ref/{v}.wav', ref_text=REF) for v in ('awa', 'karim')}
for x in L:
    torch.manual_seed(seed); t = time.time()
    w, sr = m.generate_voice_clone(text=x['say'], language='French', voice_clone_prompt=P['awa' if x['id'][0] == 'c' else 'karim'])
    sf.write(f"{out}/{x['id']}.wav", w[0], sr); print(x['id'], round(len(w[0]) / sr, 1), 's en', round(time.time() - t), 's', flush=True)
