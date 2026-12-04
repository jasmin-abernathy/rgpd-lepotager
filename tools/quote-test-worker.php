<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('RGPD_QUOTE_BOOTSTRAP',true);
require __DIR__.'/../includes/quote-test.php';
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
    require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
    require_once DOL_DOCUMENT_ROOT.'/core/modules/propale/doc/pdf_cyan.modules.php';
    if(DOL_DOCUMENT_ROOT!==$root||DOL_VERSION!=='24.0.4'||(int)$conf->entity!==1||$conf->currency!=='EUR'||getDolGlobalString('FACTURE_TVAOPTION')!=='0'||getDolGlobalString('PROPALE_ADDON_PDF','cyan')!=='cyan')throw new RuntimeException('instance');
    $expected=$issuer==='potager'?'80808739900032':'94432691700019';
    if(preg_replace('/\D/','',(string)$mysoc->idprof2)!==$expected)throw new RuntimeException('issuer');
    $conf->global->MAIN_DISABLE_ALL_MAILS=1;
    $langs->setDefaultLang('fr_FR');
    // No hooks, no persisted third party, no native create/validate, no production document directory.
    class RGPDTestPropal extends Propal {
        public function fetch_thirdparty($force_thirdparty_id=0){return 1;}
    }
    class RGPDTestHookManager extends HookManager{
        public function initHooks($arraycontext){return 0;}
        public function executeHooks($method,$parameters=array(),&$object=null,&$action=''){return 0;}
    }
    $hookmanager=new RGPDTestHookManager($db);
    rgpd_quote_dir(RGPD_TEST_DIR);
    $counts=['issuer'=>$issuer,'mode'=>$mode,'pdf'=>0,'accepted'=>0,'review'=>0,'pending'=>0];
    $mailConfig=require __DIR__.'/../config.php';
    foreach(glob(RGPD_TEST_DIR.'/RGPDQ-*.json')?:[] as $f){
        $id=basename($f,'.json');if(!rgpd_quote_valid_id($id))continue;
        $lock=rgpd_quote_lock($id,RGPD_TEST_DIR);
        try{
            $r=rgpd_quote_read($id,RGPD_TEST_DIR);if(!$r||empty($r['test']))continue;
            $state=$r['delivery']['state']??'';
            if($state==='accepted'){$counts['accepted']++;continue;}
            if($state==='review'){$counts['review']++;continue;}
            if($mode==='check'){$counts['pending']++;continue;}
            $persist=static fn(array $record)=>rgpd_quote_write($id,$record,RGPD_TEST_DIR);
            if($state==='sending'){rgpd_quote_deliver($r,$mailConfig,$persist,static fn()=>false,true);$counts['review']++;continue;}
            $b=$r['payload']??[];
            if(!rgpd_quote_auto_allowed($b)||($b['email']??'')!==RGPD_TEST_RECIPIENT)throw new DomainException('scope');
            if(($r['issuers'][$issuer]['state']??'')!=='pdf'){
                $o=rgpd_quote_catalog()[$b['offer']];
                $dir=RGPD_TEST_DIR.'/'.$id.'-'.$issuer;
                rgpd_quote_dir($dir);
                $conf->propal->multidir_output[1]=$dir;$conf->propal->dir_output=$dir;
                $p=new RGPDTestPropal($db);
                $p->id=0;$p->socid=0;$p->entity=1;$p->ref='SPECIMEN';$p->specimen=1;$p->status=Propal::STATUS_DRAFT;$p->date=time();$p->fin_validite=time()+86400*30;
                $p->ref_client=$id;$p->multicurrency_tx=1;$p->multicurrency_code='EUR';
                $p->note_public="TEST — SPÉCIMEN SANS VALEUR COMMERCIALE. Aucun devis réel, aucune commande. ".$o['label'].". Référence commune : ".$id."\n".rgpd_quote_deposit_terms($o[$issuer]);
                $s=new Societe($db);$s->id=0;$s->name=$b['company'];$s->address=$b['address'];$s->zip=$b['zip'];$s->town=$b['town'];$s->country_id=1;$s->country_code='FR';$s->email=RGPD_TEST_RECIPIENT;
                $p->thirdparty=$s;
                $line=new PropaleLigne($db);$line->desc=$o['label'].' RGPD — '.$o[$issuer.'_line'];
                if($issuer==='potager'&&$b['cms']==='WordPress'&&$b['offer']==='essentiel')$line->desc.=' Installation et configuration de Dendrila Privacy sur WordPress.';
                $line->qty=1;$line->subprice=$o[$issuer]/100;$line->total_ht=$line->subprice;$line->total_ttc=$line->subprice;$line->total_tva=0;$line->tva_tx=0;$line->remise_percent=0;$line->product_type=1;$line->fk_product=0;
                $p->lines=[$line];$p->total_ht=$line->total_ht;$p->total_ttc=$line->total_ttc;$p->total_tva=0;
                if(!$db->query('START TRANSACTION READ ONLY'))throw new RuntimeException('readonly');
                try{
                    $model=new pdf_cyan($db);$model->watermark='TEST — SPECIMEN';
                    if($model->write_file($p,$langs)<1)throw new RuntimeException('specimen-pdf');
                }finally{$db->query('ROLLBACK');}
                $pdf=$dir.'/SPECIMEN.pdf';chmod($pdf,0600);
                if(!is_file($pdf)||filesize($pdf)<100||file_get_contents($pdf,false,null,0,5)!=='%PDF-')throw new RuntimeException('pdf');
                $r['issuers'][$issuer]=['state'=>'pdf','proposal_id'=>1,'amount_cents'=>$o[$issuer],'pdf'=>$pdf,'pdf_sha256'=>hash_file('sha256',$pdf),'reference'=>'SPECIMEN','updated'=>time()];
                $persist($r);$counts['pdf']++;
            }
            if(rgpd_quote_pdf_pair($r)){
                $r=rgpd_quote_deliver($r,$mailConfig,$persist,static function($to,$subject,$body,$headers):bool{
                    return $to===RGPD_TEST_RECIPIENT&&mail($to,$subject,$body,$headers);
                },true);
                if(($r['delivery']['state']??'')==='accepted'){
                    foreach(['potager','prestadmin'] as $i){$d=RGPD_TEST_DIR.'/'.$id.'-'.$i;@unlink($d.'/SPECIMEN.pdf');@rmdir($d);}
                    $counts['accepted']++;
                }else $counts['review']++;
            }
        }catch(Throwable $e){
            if(isset($r)&&is_array($r)){
                $r['delivery']=['state'=>'review','reason'=>'test-worker-error','updated'=>time()];rgpd_quote_write($id,$r,RGPD_TEST_DIR);
            }
            fwrite(STDERR,"RGPD test worker: ".get_class($e)." ".$e->getMessage()."\n");$counts['review']++;
        }finally{fclose($lock);}
    }
    echo json_encode($counts).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"RGPD test unavailable: ".$e->getMessage()."\n");exit(1);}
