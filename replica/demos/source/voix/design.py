"""Invente des voix à partir d'une description (aucune personne réelle copiée).
python design.py <sortie> <nom=description>...   ; plusieurs voix, une phrase de référence."""
import sys, time
import soundfile as sf, torch
from qwen_tts import Qwen3TTSModel

REF = ("Bonjour, et bienvenue ! Installez-vous, je vais tout vous montrer, tranquillement. "
       "Vous allez voir : en quelques minutes, votre boutique est prête, et vos clients peuvent déjà commander.")
torch.set_num_threads(4)
t = time.time()
m = Qwen3TTSModel.from_pretrained('Qwen/Qwen3-TTS-12Hz-1.7B-VoiceDesign', device_map='cpu', dtype=torch.float32)
print('chargé en', round(time.time() - t), 's', flush=True)
for arg in sys.argv[2:]:
    name, desc = arg.split('=', 1)
    torch.manual_seed(7)
    t = time.time()
    w, sr = m.generate_voice_design(text=REF, language='French', instruct=desc)
    sf.write(f'{sys.argv[1]}/{name}.wav', w[0], sr)
    print(name, round(len(w[0]) / sr, 1), 's de voix en', round(time.time() - t), 's', flush=True)
