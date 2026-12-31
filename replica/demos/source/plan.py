# plan.py <dossier voix|-> : la voix fixe la durée de chaque scène ; le film des écrans s'y adapte.
import json,sys,os
import soundfile as sf
V=sys.argv[1]; T=json.load(open('textes.json'))
for who,L in T.items():
    t=0; out=[]
    for i,x in enumerate(L):
        s=json.load(open(f"film/{who}/{x['id']}/scene.json")); f=f"{V}/{x['id']}.wav"
        voice=sf.info(f).duration if os.path.exists(f) else len(x['say'])/14.5
        first,last=i==0,i==len(L)-1; intro=1.5 if first else 0; vs=.7 if first else .45 if last else .4
        lead=intro+1 if first else .5
        need=vs+voice+(.45 if not last else 2.6)
        if first: need=max(need,4.4)
        film=s['dur']; room=need-lead-.25
        speed=film/room if not(first or last) else 1
        speed=max(.8,min(1.35,speed)); ln=need if first or last else max(need,lead+film/speed+.25)
        ln=round(ln*30)/30
        out.append(dict(s,id=x['id'],title=x['title'],sub=x['sub'],t0=round(t,4),len=ln,lead=lead,speed=round(speed,4),intro=intro,voice=round(t+vs,3),voice_len=round(voice,2)))
        t+=ln
    json.dump(dict(total=round(t,3),h=out[0]['h'],scenes=out),open(f'plan-{who}.json','w'),ensure_ascii=False)
    print(who,round(t,1),'s',[(o['id'],round(o['len'],1),o['voice_len'],o['speed']) for o in out])
