# controle.py <dossier> [scènes] : réécoute chaque phrase par transcription, compare au texte, cherche blancs et bruits.
import sys,json,re,difflib,os,numpy as np,soundfile as sf
from faster_whisper import WhisperModel
V=sys.argv[1]; T={x['id']:x['say'] for v in json.load(open('../video/textes.json')).values() for x in v}; ids=sys.argv[2].split(',') if len(sys.argv)>2 else list(T)
n=lambda s:re.sub(r"[^\w' ]",' ',s.lower().replace('œ','oe').replace('-',' ')).split(); m=WhisperModel('small',device='cpu',compute_type='int8',cpu_threads=2)
for i in ids:
    f=f'{V}/{i}.wav'
    if not os.path.exists(f): continue
    x,sr=sf.read(f); y=np.interp(np.arange(0,len(x),sr/16000),np.arange(len(x)),x).astype('float32'); seg,_=m.transcribe(y,language='fr',initial_prompt='Ouallane, Orange Money, MTN, WhatsApp.'); t=' '.join(s.text for s in seg).strip()
    a,b=n(T[i]),n(t); d=[(' '.join(a[o[1]:o[2]]),' '.join(b[o[3]:o[4]])) for o in difflib.SequenceMatcher(None,a,b).get_opcodes() if o[0]!='equal']
    h=int(.02*sr); e=np.array([np.sqrt((x[k:k+h]**2).mean()) for k in range(0,len(x)-h,h)]); q=e<.012; best=cur=0
    for k in q: cur=cur+1 if k else 0; best=max(best,cur)
    print(f"{i:4} {len(x)/sr:5.1f}s {len(T[i])/(len(x)/sr):4.1f} car/s blanc max {best*.02:.2f}s fin {'nette' if q[-3:].all() else 'COUPÉE?'} écarts {d}")
