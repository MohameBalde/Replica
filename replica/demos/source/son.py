# son.py <vidéo> <dossier voix> <sortie.wav> : voix + musique douce composée ici (aucun droit d'auteur) + petits sons d'appui.
import sys,json,numpy as np,soundfile as sf
who,V,out=sys.argv[1:4]; SR=48000; P=json.load(open(f'plan-{who}.json')); N=int(P['total']*SR)+1; t=np.arange(N)/SR; rng=np.random.default_rng(3)
def lisse(x,w): c=np.cumsum(np.concatenate([[0],x])); i=np.arange(len(x)); a=np.maximum(0,i-w//2); b=np.minimum(len(x),i+w-w//2); return (c[b]-c[a])/w
def res(x,sr): n=int(len(x)*SR/sr); return np.interp(np.arange(n)*sr/SR,np.arange(len(x)),x)
def add(b,x,at,g=1,pan=0):
    i=int(at*SR); x=x[:max(0,N-i)]; b[i:i+len(x),0]+=x*g*(1-max(0,pan)); b[i:i+len(x),1]+=x*g*(1+min(0,pan))
hz=lambda m:440*2**((m-69)/12)
mus=np.zeros((N,2)); bpm=92; beat=60/bpm; bar=4*beat
# progression simple, majeure et calme : do, sol, la mineur, fa
CH=[[60,64,67,72],[59,62,67,74],[57,64,69,72],[57,60,65,69]]; BA=[36,43,45,41]; PAT=[0,2,1,3,2,1,3,2]
def pluck(m,d=.9): x=np.arange(int(d*SR))/SR; f=hz(m); return (np.sin(2*np.pi*f*x)+.35*np.sin(4*np.pi*f*x)*np.exp(-x*9)+.12*np.sin(2*np.pi*3.99*f*x)*np.exp(-x*22))*np.exp(-x*5.2)*np.minimum(1,x*400)
def pad(m,d): x=np.arange(int(d*SR))/SR; f=hz(m); e=np.minimum(1,x/.6)*np.minimum(1,(d-x)/.6); return sum(np.sin(2*np.pi*f*k*x+p) for k,p in ((1,0),(1.003,1),(.997,2)))/3*np.clip(e,0,1)
def bass(m,d=.7): x=np.arange(int(d*SR))/SR; f=hz(m); return np.sin(2*np.pi*f*x+.4*np.sin(2*np.pi*f*x))*np.exp(-x*3.2)*np.minimum(1,x*200)
def shake(): n=int(.05*SR); x=rng.standard_normal(n); x=np.diff(x,prepend=0); return x*np.exp(-np.arange(n)/SR*90)
b=0
while b*bar<P['total']:
    c=CH[b%4]; s=b*bar
    for m in c[:3]: add(mus,pad(m,bar+.5),s,.05)
    for i,k in enumerate(PAT): add(mus,pluck(c[k]+12*(i%8==7)),s+i*beat/2,.085*(1 if i%2==0 else .75),.35*(-1)**i)
    for i,g in ((0,1),(1.5,.6),(2.5,.75)): add(mus,bass(BA[b%4]),s+i*beat,.16*g)
    if b>0:
        for i in range(8): add(mus,shake(),s+i*beat/2,.018*(1.6 if i%4==2 else 1),.2)
    b+=1
mus*=np.clip(np.minimum(t/1.2,(P['total']-t)/2.2),0,1)[:,None]
voice=np.zeros(N); fx=np.zeros((N,2))
def click(): x=np.arange(int(.06*SR))/SR; return np.sin(2*np.pi*(1500-9000*x)*x)*np.exp(-x*95)
def pop(): x=np.arange(int(.16*SR))/SR; return np.sin(2*np.pi*(420*x+1400*x*x))*np.exp(-x*26)*np.minimum(1,x*300)
def ding(): x=np.arange(int(.9*SR))/SR; return (np.sin(2*np.pi*880*x)+.6*np.sin(2*np.pi*1318.5*np.maximum(0,x-.09))*(x>.09))*np.exp(-x*5)*np.minimum(1,x*300)
def whoosh(): n=int(.42*SR); x=np.cumsum(rng.standard_normal(n)); x-=np.convolve(x,np.ones(200)/200,'same'); x/=abs(x).max(); return x*np.sin(np.pi*np.arange(n)/n)**2
for i,s in enumerate(P['scenes']):
    x,sr=sf.read(f"{V}/{s['id']}.wav"); x=res(x,sr); i0=int(s['voice']*SR); x=x[:N-i0]; voice[i0:i0+len(x)]+=x
    if i: add(fx,whoosh(),s['t0']-.12,.05)
    g=lambda u:s['t0']+s['lead']+u/s['speed']
    for a in s['taps']: add(fx,click(),g(a['t']),.10)
    for a in s['pops']: add(fx,ding() if s['id']=='v5' else pop(),g(a['t']) if s['id']!='v5' else g(a['t'])-.5,.10 if s['id']=='v5' else .09)
# la musique s'efface sous la voix
w=int(.18*SR); env=np.sqrt(np.maximum(0,lisse(voice**2,w))); duck=1-.62*np.clip(env/.035,0,1); w=int(.25*SR); duck=lisse(duck,w)
mix=voice[:,None]*.95+mus*duck[:,None]*.62+fx; sf.write(out,mix/max(1,abs(mix).max()/.97),SR,subtype='PCM_16')
print(who,round(P['total'],1),'s voix/musique',round(20*np.log10(np.sqrt((voice[env>.03]**2).mean())/np.sqrt(((mus*duck[:,None]*.62)[env>.03]**2).mean())),1),'dB')
