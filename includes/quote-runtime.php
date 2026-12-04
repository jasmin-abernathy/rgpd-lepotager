<?php
declare(strict_types=1);
if(!defined('RGPD_QUOTE_BOOTSTRAP')){http_response_code(404);exit;}
const RGPD_QUOTE_DIR='/home/sc1leja3715/private/rgpd-quotes';
function rgpd_quote_catalog():array{
    return [
        'essentiel'=>['label'=>'Pack Essentiel','total'=>69000,'potager'=>45000,'prestadmin'=>24000,'followup'=>31000,
            'potager_line'=>'Formulaires, traceurs, confidentialité et corrections techniques ciblées.',
            'prestadmin_line'=>'Registre de base, durées de conservation, procédures et organisation documentaire.'],
        'complet'=>['label'=>'Pack Complet','total'=>99000,'potager'=>65000,'prestadmin'=>34000,'followup'=>54000,
            'potager_line'=>'Audit technique approfondi, comptes, accès et intégrations numériques.',
            'prestadmin_line'=>'Cartographie des traitements, procédures approfondies et revue des prestataires.'],
    ];
}
function rgpd_quote_recommend(array $p):?string{
    $cms=$p['cms']??null;
    if(!in_array($cms,['WordPress','Wix','Shopify','Autre CMS','Pas de site','Je ne sais pas'],true))return null;
    $tools=$p['tools']??[];
    if(!is_array($tools)||count($tools)>8)return null;
    $allowed=['Formulaire de contact','Newsletter','Réservation en ligne','E-commerce','CRM ou fichier client','Cloud partagé','Salariés ou prestataires','Données sensibles'];
    foreach($tools as $t)if(!is_string($t)||!in_array($t,$allowed,true))return null;
    $tools=array_unique($tools);$score=min(count($tools),5);
    foreach(['Données sensibles'=>3,'Salariés ou prestataires'=>1,'Newsletter'=>1,'E-commerce'=>1,'Réservation en ligne'=>1] as $t=>$weight)if(in_array($t,$tools,true))$score+=$weight;
    foreach(['register','retention','processors','trackers','forms_info'] as $k){
        $options=['Oui','Non','Je ne sais pas'];
        if($k==='trackers')$options[]='Pas de site';
        if($k==='forms_info')$options[]='Pas de formulaire';
        $v=$p[$k]??null;if(!in_array($v,$options,true))return null;
        $score+=$v==='Non'?2:($v==='Je ne sais pas'?1:0);
    }
    if(in_array($cms,['Pas de site','Je ne sais pas'],true))return 'diagnostic';
    if($cms==='Autre CMS')return 'custom';
    return $score>=9?'complet':'essentiel';
}
function rgpd_quote_id(string $nonce):string{
    if(!preg_match('/^[a-f0-9]{48}$/D',$nonce))throw new InvalidArgumentException('Référence de demande invalide.');
    return 'RGPDQ-'.substr(hash('sha256',$nonce),0,40);
}
function rgpd_quote_valid_id(string $id):bool{return preg_match('/^RGPDQ-[a-f0-9]{40}$/D',$id)===1;}
function rgpd_quote_path(string $id,string $dir=RGPD_QUOTE_DIR):string{
    if(!rgpd_quote_valid_id($id))throw new InvalidArgumentException('invalid-reference');
    return $dir.'/'.$id.'.json';
}
function rgpd_quote_dir(string $dir=RGPD_QUOTE_DIR):void{
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('quote-storage');
    if(is_link($dir)||(fileperms($dir)&0077)!==0||!is_writable($dir))throw new RuntimeException('quote-storage');
}
function rgpd_quote_read(string $id,string $dir=RGPD_QUOTE_DIR):?array{
    $p=rgpd_quote_path($id,$dir);
    if(!file_exists($p))return null;
    if(is_link($p)||!is_file($p)||(fileperms($p)&0077)!==0)throw new RuntimeException('quote-record-permissions');
    $r=json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($r)||($r['id']??null)!==$id)throw new RuntimeException('quote-record-invalid');
    return $r;
}
function rgpd_quote_write(string $id,array $r,string $dir=RGPD_QUOTE_DIR):void{
    $path=rgpd_quote_path($id,$dir);$tmp=tempnam($dir,'.quote-');
    if(!$tmp)throw new RuntimeException('quote-write');
    try{
        chmod($tmp,0600);
        if(file_put_contents($tmp,json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),LOCK_EX)===false||!rename($tmp,$path))throw new RuntimeException('quote-write');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function rgpd_quote_lock(string $id,string $dir=RGPD_QUOTE_DIR){
    $p=rgpd_quote_path($id,$dir).'.lock';$old=umask(0077);
    try{$f=fopen($p,'c');}finally{umask($old);}
    if(!$f||!flock($f,LOCK_EX))throw new RuntimeException('quote-lock');
    return $f;
}
function rgpd_quote_enqueue(string $id,array $payload,string $dir=RGPD_QUOTE_DIR):array{
    rgpd_quote_dir($dir);$lock=rgpd_quote_lock($id,$dir);
    try{
        $fingerprint=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $old=rgpd_quote_read($id,$dir);
        if($old){
            if(!hash_equals((string)($old['fingerprint']??''),$fingerprint))throw new DomainException('Cette demande a déjà été enregistrée. Fermez puis rouvrez le formulaire pour une autre demande.');
            return ['created'=>false,'id'=>$id];
        }
        $r=['id'=>$id,'fingerprint'=>$fingerprint,'created_at'=>time(),'payload'=>$payload,'issuers'=>['potager'=>['state'=>'pending'],'prestadmin'=>['state'=>'pending']]];
        rgpd_quote_write($id,$r,$dir);
        return ['created'=>true,'id'=>$id];
    }finally{fclose($lock);}
}
function rgpd_quote_complete(array $r):bool{
    return in_array($r['issuers']['potager']['state']??null,['ready','pdf'],true)&&in_array($r['issuers']['prestadmin']['state']??null,['ready','pdf'],true);
}

function rgpd_quote_pdf_pair(array $r):bool{
    return ($r['issuers']['potager']['state']??null)==='pdf'&&($r['issuers']['prestadmin']['state']??null)==='pdf';
}
function rgpd_quote_auto_allowed(array $p):bool{
    return isset(rgpd_quote_catalog()[$p['offer']??''])&&in_array($p['cms']??null,['WordPress','Wix','Shopify'],true);
}

const RGPD_QUOTE_DEPOSIT_PERCENT=20;
function rgpd_quote_deposit(int $amount):int{
    if($amount<0)throw new InvalidArgumentException('negative-quote');
    return intdiv($amount*RGPD_QUOTE_DEPOSIT_PERCENT+50,100);
}
function rgpd_quote_money(int $amount):string{
    return number_format($amount/100,2,',',' ').' €';
}
function rgpd_quote_deposit_terms(int $amount):string{
    $deposit=rgpd_quote_deposit($amount);
    return 'Conditions de règlement : acompte de '.RGPD_QUOTE_DEPOSIT_PERCENT.' % TTC, soit '.rgpd_quote_money($deposit).', à régler lors de la signature de ce devis. Solde restant : '.rgpd_quote_money($amount-$deposit).' (80 %).';
}
