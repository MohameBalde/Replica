<?php
use App\Models\{Store,Order,DailyVisit}; use App\Support\Period; use Carbon\CarbonImmutable; use Illuminate\Support\Facades\DB;
$now=CarbonImmutable::now(Period::TZ); $s=Store::where('slug','nimstore')->first();
// [numéro, nom, il y a N jours, statut, paiement, livraison prévue, réseau]
$rows=[[1001,'Aïcha Bah',6,'completed','paid',null,'whatsapp'],[1002,'Moussa Condé',5,'completed','paid',null,'tiktok'],[1003,'Mamadou Diallo',4,'completed','paid',null,'facebook'],[1005,'Ibrahima Sow',3,'completed','paid',null,'tiktok'],
[1006,'Oumou Barry',2,'completed','paid',null,'whatsapp'],[1007,'Sékou Touré',1,'confirmed','confirming',1,'tiktok'],[1004,'Fatou Camara',0,'confirmed','unpaid',0,'tiktok'],[1008,'Sékou Keita',0,'pending','confirming',1,'facebook']];
foreach($rows as [$n,$name,$ago,$st,$pay,$on,$src]){
  $o=$s->orders()->where('number',$n)->first(); $at=$now->subDays($ago)->setTime(9+$n%8,12+$n%40)->min($now->subMinutes(25))->utc();
  $o->forceFill(['customer_name'=>$name,'status'=>$st,'payment_status'=>$pay,'source'=>$src,'whatsapp_sent_at'=>$at,'deliver_on'=>$on===null?null:$now->addDays($on)->toDateString(),'deliver_from'=>$on===null?null:'14:00','deliver_to'=>$on===null?null:'18:00',
    'courier_token'=>null,'courier_link_at'=>null,'courier_issue'=>null,'courier_issue_at'=>null,'delivered_at'=>$st==='completed'?$at:null,'reminded_at'=>null])->save();
  DB::table('orders')->where('id',$o->id)->update(['created_at'=>$at->toDateTimeString(),'updated_at'=>$at->toDateTimeString()]);
}
echo json_encode(DB::table('daily_visits')->limit(3)->get()),"\n";
foreach(range(0,6) as $d) foreach(['tiktok'=>[31,24,38,29,42,35,27],'whatsapp'=>[18,12,20,15,22,17,14],'facebook'=>[9,7,12,8,11,10,6]] as $src=>$v){
  DB::table('daily_visits')->updateOrInsert(['store_id'=>$s->id,'day'=>$now->subDays($d)->toDateString(),'source'=>$src],['visits'=>$v[$d]]); }
