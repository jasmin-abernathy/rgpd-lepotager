<?php
declare(strict_types=1);
define('RGPD_QUOTE_BOOTSTRAP',true);
require __DIR__.'/../includes/quote-delivery.php';
function must(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$dir=sys_get_temp_dir().'/rgpd-mail-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    $id=rgpd_quote_id(bin2hex(random_bytes(24)));$c=['from_email'=>'site@example.test','potager_email'=>'potager@example.test','prestadmin_email'=>'prestadmin@example.test'];
    $r=['id'=>$id,'payload'=>['offer'=>'essentiel','cms'=>'WordPress','email'=>'client@example.test','source'=>'direct','followup'=>true],'issuers'=>[]];
    foreach(['potager'=>45000,'prestadmin'=>24000] as $issuer=>$amount){
        $path=$dir.'/'.$issuer.'.pdf';file_put_contents($path,"%PDF-1.4\n".str_repeat($issuer,40));
        $r['issuers'][$issuer]=['state'=>'pdf','proposal_id'=>1,'amount_cents'=>$amount,'pdf'=>$path,'pdf_sha256'=>hash_file('sha256',$path)];
    }
    $writes=[];$calls=0;$persist=function($x)use(&$writes){$writes[]=$x;};
    $send=function($to,$subject,$body,$headers)use(&$calls){
        $calls++;must($to==='client@example.test','recipient');must(substr_count($body,'Content-Type: application/pdf')===2,'two attachments');
        must(str_contains($headers,'multipart/mixed'),'mime');
        $parts=explode("\r\n\r\n",$body,3);$plain=base64_decode(explode("\r\n--",$parts[1],2)[0]);
        must(str_contains($plain,'138,00 €')&&str_contains($plain,'90,00 €')&&str_contains($plain,'48,00 €'),'deposit amounts in email');return true;
    };
    $partial=$r;$partial['issuers']['potager']['state']='ready';
    must(rgpd_quote_deliver($partial,$c,$persist,$send)===$partial&&$calls===0,'no partial send');
    $custom=$r;$custom['payload']['cms']='Autre CMS';
    must(rgpd_quote_deliver($custom,$c,$persist,$send)['delivery']['state']==='review'&&$calls===0,'custom refused');
    $done=rgpd_quote_deliver($r,$c,$persist,$send);
    must($done['delivery']['state']==='accepted'&&!isset($done['payload'])&&$calls===1,'accepted once, purged identity');
    must($writes[count($writes)-2]['delivery']['state']==='sending','handoff persisted first');
    rgpd_quote_deliver($done,$c,$persist,$send);must($calls===1,'idempotent delivery');
    $amb=$r;$amb['delivery']['state']='sending';
    must(rgpd_quote_deliver($amb,$c,$persist,$send)['delivery']['state']==='review'&&$calls===1,'uncertain send not repeated');
    $failed=rgpd_quote_deliver($r,$c,$persist,static fn()=>false);
    must($failed['delivery']['state']==='review'&&isset($failed['payload']),'failed mail requires review');
    file_put_contents($r['issuers']['potager']['pdf'],'invalid');
    must(rgpd_quote_deliver($r,$c,$persist,$send)['delivery']['state']==='review'&&$calls===1,'corrupt document blocked');
    echo "RGPD paired mail, fixed scope, duplicate protection and failure handling OK\n";
}finally{foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);}
