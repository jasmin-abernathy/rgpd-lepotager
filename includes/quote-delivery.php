<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('RGPD_QUOTE_BOOTSTRAP')){http_response_code(404);exit;}
require_once __DIR__.'/quote-runtime.php';
require_once __DIR__.'/quote-email.php';

// Assemble only when both native, validated documents are available. No payment or invoice.
function rgpd_quote_message(array $r,array $config,bool $test=false):array{
    if(!empty($r['test'])!==$test)throw new DomainException('delivery-mode');
    if(!rgpd_quote_pdf_pair($r)||!rgpd_quote_valid_id($r['id']??'')||!rgpd_quote_auto_allowed($r['payload']??[]))throw new DomainException('delivery-scope');
    $p=$r['payload'];$o=rgpd_quote_catalog()[$p['offer']];
    $to=$p['email']??'';$from=$config['from_email']??'';
    $replyAddresses=[$config['potager_email']??'',$config['prestadmin_email']??''];
    foreach(array_merge([$to,$from],$replyAddresses) as $email)if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$email))throw new DomainException('delivery-address');
    $reply=implode(', ',array_values(array_unique($replyAddresses)));
    $boundary='rgpd_'.bin2hex(random_bytes(24));
    $subject=($test?'[TEST — sans valeur commerciale] ':'').'Vos deux devis RGPD — '.$o['label'];
    [$plain,$html]=rgpd_quote_email_content($r,$test);
    $alternative='rgpd_alt_'.bin2hex(random_bytes(24));
    // multipart/mixed holds the alternatives as its first child, then the two PDF attachments.
    $mime="--".$boundary."\r\nContent-Type: multipart/alternative; boundary=\"".$alternative."\"\r\n\r\n";
    foreach(['plain'=>$plain,'html'=>$html] as $format=>$content){
        $mime.="--".$alternative."\r\nContent-Type: text/".$format."; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($content));
    }
    $mime.="--".$alternative."--\r\n";
    foreach(['potager'=>'Le-Potager-du-Web','prestadmin'=>'Prestadmin57'] as $issuer=>$label){
        $q=$r['issuers'][$issuer];
        if(($q['amount_cents']??null)!==$o[$issuer]||!is_int($q['proposal_id']??null)||$q['proposal_id']<=0)throw new DomainException('delivery-amount');
        $path=$q['pdf']??'';$hash=$q['pdf_sha256']??'';
        if(!is_string($path)||!is_file($path)||is_link($path)||filesize($path)<100||filesize($path)>8388608)throw new RuntimeException('delivery-pdf');
        $data=file_get_contents($path);
        if($data===false||!str_starts_with($data,'%PDF-')||!is_string($hash)||!hash_equals($hash,hash('sha256',$data)))throw new RuntimeException('delivery-pdf-hash');
        $name=($test?'TEST-':'').'Devis-RGPD-'.$label.'.pdf';
        $mime.="--".$boundary."\r\nContent-Type: application/pdf; name=\"".$name."\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"".$name."\"\r\n\r\n".chunk_split(base64_encode($data));
    }
    $mime.="--".$boundary."--\r\n";
    $headers=['MIME-Version: 1.0','From: RGPD au propre <'.$from.'>','Reply-To: '.$reply,'Message-ID: <'.strtolower($r['id']).'@lepotager.org>','Content-Type: multipart/mixed; boundary="'.$boundary.'"'];
    return [$to,'=?UTF-8?B?'.base64_encode($subject).'?=',$mime,implode("\r\n",$headers)];
}
function rgpd_quote_deliver(array $r,array $config,callable $persist,callable $transport,bool $test=false):array{
    if(in_array($r['delivery']['state']??null,['accepted','review'],true))return $r;
    if(($r['delivery']['state']??null)==='sending'){
        // A crash after handoff is ambiguous. Never automatically send again.
        $r['delivery']=['state'=>'review','reason'=>'uncertain-handoff','updated'=>time()];$persist($r);return $r;
    }
    if(!rgpd_quote_pdf_pair($r))return $r;
    try{$mail=rgpd_quote_message($r,$config,$test);}catch(Throwable $e){
        $r['delivery']=['state'=>'review','reason'=>'document-or-address','updated'=>time()];$persist($r);return $r;
    }
    $r['delivery']=['state'=>'sending','updated'=>time()];$persist($r);
    try{$accepted=$transport(...$mail)===true;}catch(Throwable $e){$accepted=false;}
    $r['delivery']=['state'=>$accepted?'accepted':'review','updated'=>time()];
    if($accepted){
        unset($r['payload']);$r['completed_at']=time();
        foreach(['potager','prestadmin'] as $issuer)unset($r['issuers'][$issuer]['pdf'],$r['issuers'][$issuer]['pdf_sha256']);
    }else{$r['delivery']['reason']='mail-handoff-failed-or-uncertain';}
    $persist($r);return $r;
}
