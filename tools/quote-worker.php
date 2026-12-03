<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('RGPD_QUOTE_BOOTSTRAP',true);
require __DIR__.'/../includes/quote-native.php';
require __DIR__.'/../includes/quote-delivery.php';
$issuer=$argv[1]??'';$mode=$argv[2]??'check';
if(!in_array($issuer,['potager','prestadmin'],true)||!in_array($mode,['check','run'],true))exit(2);
umask(0077);
$root=$issuer==='potager'?'/home/sc1leja3715/public_html/gestion':'/home/sc1leja3715/gestion.prestadmin57.fr';
try{
    foreach(['NOLOGIN','NOSESSION','NOREQUIREMENU','NOREQUIREHTML','NOREQUIREAJAX'] as $n)if(!defined($n))define($n,1);
    require $root.'/master.inc.php';
    require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
    require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
    require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
    $siret=$issuer==='potager'?'80808739900032':'94432691700019';
    $dbhash=$issuer==='potager'?'7e1259fb1181225732950ed934af8666a7b552cec5a71a7b8edec09a23ea6d71':'7073863243fca82e75c465314a6b016cf135481b9342f475487e4c0eba545c50';
    if(DOL_DOCUMENT_ROOT!==$root||!hash_equals($dbhash,hash('sha256',$conf->db->name))||DOL_VERSION!=='24.0.4'||
       (int)$conf->entity!==1||$conf->currency!=='EUR'||!isModEnabled('propal')||!isModEnabled('societe')||
       getDolGlobalString('FACTURE_TVAOPTION')!=='0'||preg_replace('/\D/','',(string)$mysoc->idprof2)!==$siret||
       (int)$mysoc->country_id!==1)throw new RuntimeException('instance-review');
    $user=new User($db);$loaded=$issuer==='potager'?$user->fetch(1):$user->fetch(0,'prestadmin');
    if($loaded<=0||!$user->statut||!$user->admin)throw new RuntimeException('worker-user');
    $user->loadRights();if(!$user->hasRight('propal','creer'))throw new RuntimeException('worker-rights');
    $langs->setDefaultLang('fr_FR');
    // Suppress native triggers/mail; send a single paired message only via the guarded outbox.
    $conf->global->MAIN_DISABLE_ALL_MAILS=1;
    rgpd_quote_dir();
    $count=0;$review=0;$ready=0;$retry=0;$pending=0;$sent=0;
    $mailConfig=require __DIR__.'/../config.php';
    $started=microtime(true);
    foreach(glob(RGPD_QUOTE_DIR.'/RGPDQ-*.json')?:[] as $f){
        if($mode==='run'&&($count>=30||microtime(true)-$started>35))break;
        $id=basename($f,'.json');if(!rgpd_quote_valid_id($id))continue;
        $lock=rgpd_quote_lock($id);
        try{
            $r=rgpd_quote_read($id);if(!$r)continue;
            $old=$r['issuers'][$issuer]??[];
            $delivery=$r['delivery']['state']??null;
            if($delivery==='accepted'){$sent++;continue;}
            if($delivery==='review'){$review++;continue;}
            if(($old['state']??'')==='review'||($r['issuers'][$issuer==='potager'?'prestadmin':'potager']['state']??'')==='review'){$review++;continue;}
            if($mode==='check'){
                if(in_array($old['state']??'',['ready','pdf'],true))$ready++;else $pending++;
                continue;
            }
            $count++;
            $persist=static function(array $record)use($id):void{rgpd_quote_write($id,$record);};
            try{
                if($delivery==='sending'){$r=rgpd_quote_deliver($r,$mailConfig,$persist,static fn()=>false);$review++;continue;}
                if(!is_array($r['payload']??null)||!rgpd_quote_auto_allowed($r['payload']))throw new DomainException('missing-or-custom-request');
                if(!in_array($old['state']??'',['ready','pdf'],true)){
                    $r['issuers'][$issuer]=rgpd_qnative($id,$r['payload'],$issuer,isset($old['proposal_id'])?(int)$old['proposal_id']:null);
                    $persist($r);
                }
                if(rgpd_quote_complete($r)&&($r['issuers'][$issuer]['state']??'')==='ready'){
                    $r['issuers'][$issuer]=rgpd_qpdf($id,$r['payload'],$issuer,(int)$r['issuers'][$issuer]['proposal_id']);
                    $persist($r);
                }
                if(rgpd_quote_pdf_pair($r)){
                    $r=rgpd_quote_deliver($r,$mailConfig,$persist,static fn(string $to,string $subject,string $body,string $headers):bool=>mail($to,$subject,$body,$headers));
                    if(($r['delivery']['state']??'')==='accepted')$sent++;else $review++;
                }elseif(in_array($r['issuers'][$issuer]['state']??'',['ready','pdf'],true))$ready++;
                else $pending++;
            }catch(Throwable $e){
                $old=$r['issuers'][$issuer]??[];
                $attempts=(int)($old['attempts']??0)+1;
                $state=$e instanceof DomainException||$attempts>=5?'review':($old['state']??'pending');
                $r['issuers'][$issuer]=array_replace($old,['state'=>$state,'attempts'=>$attempts,'updated'=>time(),'reason'=>$e instanceof DomainException?'identity-or-scope-review':'native-error']);
                $persist($r);
                if($state==='review')$review++;else $retry++;
            }
        }finally{fclose($lock);}
    }
    echo json_encode(['issuer'=>$issuer,'mode'=>$mode,'ready'=>$ready,'pending'=>$pending,'review'=>$review,'retry'=>$retry,'processed'=>$count,'mail_accepted'=>$sent]).PHP_EOL;
    if($retry)exit(1);
}catch(Throwable $e){fwrite(STDERR,"RGPD quote worker unavailable\n");exit(1);}
