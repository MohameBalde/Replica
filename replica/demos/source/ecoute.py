# ecoute.py <vidéo> : transcrit le mélange final (voix + musique) et compare au texte prévu, avec le décalage voix / scène.
import sys,json,re,difflib,subprocess,numpy as np
from faster_whisper import WhisperModel
v=sys.argv[1]; raw=subprocess.run(['ffmpeg','-loglevel','error','-i',f'final/wanllan-{v}.mp4','-ac','1','-ar','16000','-f','f32le','-'],capture_output=True).stdout; x=np.frombuffer(raw,'float32')
P=json.load(open(f'plan-{v}.json'))['scenes']; T={s['id']:s['say'] for s in json.load(open('textes.json'))[v]}
m=WhisperModel('small',device='cpu',compute_type='int8',cpu_threads=2); seg,_=m.transcribe(x,language='fr',word_timestamps=True,initial_prompt='Ouallane, Orange Money, MTN, WhatsApp.'); W=[w for s in seg for w in s.words]
n=lambda s:re.sub(r"[^\w' ]",' ',s.lower().replace('-',' ')).split(); a=n(' '.join(T[s['id']] for s in P)); b=n(' '.join(w.word for w in W)); r=difflib.SequenceMatcher(None,a,b)
print(v,'mots reconnus',round(sum(z.size for z in r.get_matching_blocks())/len(a)*100),'%',[(' '.join(a[o[1]:o[2]]),' '.join(b[o[3]:o[4]])) for o in r.get_opcodes() if o[0]!='equal'])
