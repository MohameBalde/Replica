# finir.py <brut> <fin> : coupe les blancs, ramène chaque phrase au même volume et à un débit posé, sans toucher au timbre.
import sys,json,subprocess,os,numpy as np,soundfile as sf
A,B=sys.argv[1:3]; os.makedirs(B,exist_ok=True); T={x['id']:x['say'] for v in json.load(open('../video/textes.json')).values() for x in v}
for i,s in T.items():
    if not os.path.exists(f'{A}/{i}.wav'): continue
    x,sr=sf.read(f'{A}/{i}.wav'); h=int(.01*sr); e=np.array([np.sqrt((x[k:k+h]**2).mean()) for k in range(0,len(x)-h,h)]); on=np.where(e>.006)[0]; a=max(0,on[0]*h-int(.03*sr)); b=min(len(x),(on[-1]+1)*h+int(.08*sr)); tail=e[-3:].max()/e.max(); x=x[a:b].copy()
    f=int(.04*sr); x[-f:]*=np.linspace(1,0,f); x[:int(.01*sr)]*=np.linspace(0,1,int(.01*sr)); d=len(x)/sr; rate=len(s)/d; k=max(.86,min(1,16.2/rate))
    v=x[np.abs(x)>.01]; x*=.12/np.sqrt((v**2).mean()); x=np.tanh(x*1.05)/1.05; x=np.concatenate([x,np.zeros(int(.12*sr))]); sf.write('t.wav',x,sr)
    subprocess.run(['ffmpeg','-y','-loglevel','error','-i','t.wav','-af',f'highpass=f=70,atempo={k:.3f}','-ar','48000',f'{B}/{i}.wav'],check=True)
    print(i,f'{d:.1f}s → {d/k:.1f}s débit {rate:.1f} → {rate*k:.1f} car/s, fin à {tail*100:.0f} % du volume')
