<?php
// Données de la vidéo : noms et numéros fictifs, sur une copie de la base de démonstration.
use App\Models\{Store,User,TeamAction,SubscriptionPayment,Order}; use App\Support\Period; use Carbon\CarbonImmutable;
$now=CarbonImmutable::now(Period::TZ);
$boss=User::find(1); $boss->forceFill(['name'=>'Aïssatou Camara'])->save();
$team=User::where('phone','224620000090')->first() ?? User::factory()->create(['name'=>'Équipe Wanllan','phone'=>'224620000090','password'=>bcrypt('password')]);
$team->forceFill(['is_team'=>true])->save();
$list=[['Kadé Mode','kade-mode','Kadiatou Sylla','Labé','merchant',4,34,86],['Tech Madina','tech-madina','Ibrahima Sow','Conakry','pro',210,58,143],['Chez Fanta Pagnes','chez-fanta','Fanta Keïta','Kankan','merchant',95,41,67],
['Sneakers 224','sneakers-224','Mamadou Barry','Conakry','free',null,12,9],['Belle Peau Nzérékoré','belle-peau','Hawa Kolié','Nzérékoré','free',null,9,4]];
foreach($list as $i=>[$n,$slug,$owner,$city,$plan,$days,$p,$o]){
  if(Store::where('slug',$slug)->exists()) continue;
  $u=User::factory()->create(['name'=>$owner,'phone'=>'2246200000'.(20+$i)]);
  $s=new Store(['name'=>$n,'slug'=>$slug,'whatsapp_number'=>$u->phone,'city'=>$city,'description'=>'Boutique de démonstration','welcome_message'=>'']); $s->user()->associate($u);
  $s->forceFill(['plan'=>$plan,'plan_expires_at'=>$days?$now->addDays($days):null])->save(); $s->forceFill(['created_at'=>$now->subDays([64,120,88,3,1][$i])])->save();
  foreach(range(1,$p) as $k){ $pr=$s->products()->create(['name'=>"Article $k",'slug'=>"article-$k",'position'=>$k]); $pr->variants()->create(['price'=>50000]); }
  if($plan!=='free'){ $amount=App\Support\Plans::all()[$plan]['monthly']; $s->subscriptionPayments()->forceCreate(['store_id'=>$s->id,'plan'=>$plan,'months'=>1,'amount'=>$amount,'method'=>'orange_money','reference'=>'PP2612'.(10+$i).'.0'.$i,'period_start'=>$now->subDays(26),'period_end'=>$now->addDays($days),'created_at'=>$now->subDays($i+3)]);
    TeamAction::forceCreate(['user_id'=>$team->id,'store_id'=>$s->id,'store_name'=>$n,'action'=>'paiement','details'=>gnf($amount).', 1 mois','created_at'=>$now->subDays($i+3)]); }
}
echo Store::count(),' boutiques ; équipe ',$team->id,"\n";
$s=Store::where('slug','nimstore')->first();
foreach($s->orders()->with('items','paymentMethod')->orderBy('number')->get() as $o) echo $o->number,' ',$o->id,' ',$o->customer_name,' ',$o->status,' ',$o->payment_status ?? '',' ',$o->total,' ',$o->deliver_on,"\n";
