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
    foreach(['direct','potager','prestadmin'] as $source){
        foreach([false,true] as $isTest){
            $sample=$r;$sample['payload']['source']=$source;$sample['test']=$isTest;
            [$recipient,$subject,$mime,$headers]=rgpd_quote_message($sample,$c,$isTest);
            must($recipient==='client@example.test','reply list does not change recipient');
            must(preg_match('/^Reply-To: potager@example\.test, prestadmin@example\.test\r?$/m',$headers)===1,'both reply addresses for every source and mode');
            must(!preg_match('/^(Cc|Bcc):/mi',$headers),'no automatic copy');
        }
    }
    $invalid=$c;$invalid['prestadmin_email']="bad@example.test\r\nBcc: other@example.test";
    try{rgpd_quote_message($r,$invalid);throw new RuntimeException('invalid reply accepted');}catch(DomainException $e){must($e->getMessage()==='delivery-address','invalid second reply blocked');}
    $test=$r;$test['test']=true;
    [$plain,$html]=rgpd_quote_email_content($test,true);
    must(str_contains($plain,'MODE TEST')&&str_contains($html,'MODE TEST'),'test banner both versions');
    must(str_contains($html,'#274b3a')&&str_contains($html,'#9d2941'),'brand colors');
    must(!preg_match('/<(script|img|iframe|form)\b/i',$html),'no active or remote media');
    $complete=$r;$complete['payload']['offer']='complet';$complete['payload']['followup']=false;
    foreach(rgpd_quote_email_content($complete,false) as $content){
        must(str_contains($content,'990,00 €')&&str_contains($content,'198,00 €')&&str_contains($content,'130,00 €')&&str_contains($content,'68,00 €')&&str_contains($content,'792,00 €'),'complete figures');
        must(!str_contains($content,'suivi annuel')&&!str_contains($content,'MODE TEST'),'optional copy excluded');
    }
    $writes=[];$calls=0;$persist=function($x)use(&$writes){$writes[]=$x;};
    $send=function($to,$subject,$body,$headers)use(&$calls){
        $calls++;must($to==='client@example.test','recipient');must(substr_count($body,'Content-Type: application/pdf')===2,'two attachments');
        must(str_contains($headers,'multipart/mixed'),'mime');
        must(substr_count($body,'Content-Type: multipart/alternative')===1,'nested alternative');
        foreach(['plain','html'] as $format){
            must(preg_match('/Content-Type: text\/'.$format.'; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\r\n]+)\r\n--rgpd_alt_/',$body,$matches)===1,'body part '.$format);
            $content=base64_decode($matches[1],true);
            must(is_string($content)&&str_contains($content,'138,00 €')&&str_contains($content,'90,00 €')&&str_contains($content,'48,00 €')&&str_contains($content,'552,00 €'),'deposit and balance amounts '.$format);
            must(!str_contains($content,'MODE TEST'),'no test banner in live email');
            must(str_contains($content,'suivi annuel'),'followup details');
        }
        return true;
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
