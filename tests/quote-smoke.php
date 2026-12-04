<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('RGPD_QUOTE_BOOTSTRAP',true);
require __DIR__.'/../includes/quote-runtime.php';
$ok=static function(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);};
$a=['cms'=>'WordPress','tools'=>[],'register'=>'Oui','retention'=>'Oui','processors'=>'Oui','trackers'=>'Oui','forms_info'=>'Oui'];
$ok(rgpd_quote_recommend($a)==='essentiel','essential recommendation');
$ok(rgpd_quote_recommend(array_replace($a,['tools'=>['Données sensibles','E-commerce','Newsletter'],'register'=>'Non','retention'=>'Non']))==='complet','complete recommendation');
$ok(rgpd_quote_recommend(array_replace($a,['cms'=>'Pas de site']))==='diagnostic','no automatic quote for diagnostic');
$ok(rgpd_quote_recommend(array_replace($a,['cms'=>'Autre CMS']))==='custom','custom CMS stays manual');
$ok(!rgpd_quote_auto_allowed(['offer'=>'essentiel','cms'=>'Autre CMS']),'custom payload refused even with fixed offer');
$ok(rgpd_quote_auto_allowed(['offer'=>'essentiel','cms'=>'WordPress']),'fixed scope eligible');
$ok(rgpd_quote_recommend(array_replace($a,['tools'=>['Unknown']]))===null,'unknown input refused');
$ok(rgpd_quote_recommend(array_diff_key($a,['trackers'=>1]))===null,'missing answer refused');
$c=rgpd_quote_catalog();
$ok($c['essentiel']['potager']===45000&&$c['essentiel']['prestadmin']===24000&&$c['essentiel']['total']===69000,'essential shares');
$ok($c['complet']['potager']===65000&&$c['complet']['prestadmin']===34000&&$c['complet']['total']===99000,'complete shares');
foreach($c as $o){$ok($o['potager']+$o['prestadmin']===$o['total'],'catalog invariant');$ok(rgpd_quote_deposit($o['potager'])+rgpd_quote_deposit($o['prestadmin'])===rgpd_quote_deposit($o['total']),'deposit split invariant');}
$ok(rgpd_quote_deposit(45000)===9000&&rgpd_quote_deposit(24000)===4800,'essential deposits');
$ok(rgpd_quote_deposit(65000)===13000&&rgpd_quote_deposit(34000)===6800,'complete deposits');
$ok(str_contains(rgpd_quote_deposit_terms(45000),'90,00 €')&&str_contains(rgpd_quote_deposit_terms(45000),'360,00 €'),'deposit and remainder in PDF terms');
$d=sys_get_temp_dir().'/rgpdq-test-'.bin2hex(random_bytes(8));$id=rgpd_quote_id(bin2hex(random_bytes(24)));
try{
    $p=['offer'=>'essentiel','name'=>'Fixture only','email'=>'fixture@example.test'];
    $ok(rgpd_quote_enqueue($id,$p,$d)['created'],'first enqueue');
    $ok(!rgpd_quote_enqueue($id,$p,$d)['created'],'retry is idempotent');
    $r=rgpd_quote_read($id,$d);$ok(!rgpd_quote_complete($r),'initially pending');
    $r['issuers']['potager']=['state'=>'ready','proposal_id'=>1];
    $ok(!rgpd_quote_complete($r),'partial pair not complete');
    $r['issuers']['prestadmin']=['state'=>'ready','proposal_id'=>2];
    $ok(rgpd_quote_complete($r),'both ready');
    $denied=false;try{rgpd_quote_enqueue($id,array_replace($p,['offer'=>'complet']),$d);}catch(DomainException $e){$denied=true;}
    $ok($denied,'changed request refused');
    $ok((fileperms(rgpd_quote_path($id,$d))&0777)===0600,'private record');
    $ok((fileperms($d)&0777)===0700,'private queue');
}finally{
    foreach(glob($d.'/*')?:[] as $f)unlink($f);
    if(is_dir($d))rmdir($d);
}
echo "RGPD quote catalogue, recommendation, privacy and queue idempotence OK\n";
