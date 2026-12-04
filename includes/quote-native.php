<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!defined('RGPD_QUOTE_BOOTSTRAP'))define('RGPD_QUOTE_BOOTSTRAP',true);
require_once __DIR__.'/quote-runtime.php';
require_once __DIR__.'/quote-model.php';
function rgpd_qnorm(string $s):string{return mb_strtolower(trim(preg_replace('/\s+/u',' ',$s)??''),'UTF-8');}
function rgpd_qsql(string $s):string{global $db;return "'".$db->escape($s)."'";}
function rgpd_qquery(string $sql){global $db;$q=$db->query($sql);if(!$q)throw new RuntimeException('native-query');return $q;}
function rgpd_qcustomer_matches(Societe $s,array $b):bool{
    $name=$b['company']!==''?$b['company']:$b['name'];
    return (int)$s->country_id===1&&(int)$s->status===1&&(int)$s->client>0&&
        rgpd_qnorm((string)$s->name)===rgpd_qnorm($name)&&rgpd_qnorm((string)$s->email)===rgpd_qnorm($b['email'])&&
        rgpd_qnorm((string)$s->address)===rgpd_qnorm($b['address'])&&rgpd_qnorm((string)$s->zip)===rgpd_qnorm($b['zip'])&&
        rgpd_qnorm((string)$s->town)===rgpd_qnorm($b['town'])&&
        ($b['siren']===''||preg_replace('/\D/','',(string)$s->idprof1)===$b['siren']);
}
function rgpd_qcustomer(array $b):Societe{
    global $db,$user;
    $where='LOWER(email)=LOWER('.rgpd_qsql($b['email']).')';
    if($b['siren']!=='')$where.=" OR REPLACE(siren,' ','')=".rgpd_qsql($b['siren']);
    $q=rgpd_qquery('SELECT rowid FROM '.MAIN_DB_PREFIX.'societe WHERE entity=1 AND ('.$where.')');
    if($db->num_rows($q)>1)throw new DomainException('customer-ambiguous');
    $s=new Societe($db);
    if($db->num_rows($q)===1){
        if($s->fetch((int)$db->fetch_object($q)->rowid)<=0||!rgpd_qcustomer_matches($s,$b))throw new DomainException('customer-review');
        return $s;
    }
    $s->name=$b['company']!==''?$b['company']:$b['name'];
    $s->client=2;$s->status=1;$s->code_client='auto';$s->email=$b['email'];$s->address=$b['address'];$s->zip=$b['zip'];$s->town=$b['town'];
    $s->country_id=1;$s->particulier=$b['company']===''?1:0;$s->idprof1=$b['siren'];$s->default_lang='fr_FR';
    $id=$s->create($user,1);
    if($id<=0)throw new RuntimeException('prospect-create');
    $s=new Societe($db);
    if($s->fetch($id)<=0||!rgpd_qcustomer_matches($s,$b))throw new RuntimeException('prospect-verify');
    return $s;
}
function rgpd_qproposal(string $ref):?Propal{
    global $db;
    $q=rgpd_qquery('SELECT rowid FROM '.MAIN_DB_PREFIX.'propal WHERE entity=1 AND ref_ext='.rgpd_qsql($ref));
    if($db->num_rows($q)>1)throw new DomainException('duplicate-proposal-reference');
    if(!$db->num_rows($q))return null;
    $p=new Propal($db);
    if($p->fetch((int)$db->fetch_object($q)->rowid)<=0)throw new RuntimeException('proposal-read');
    return $p;
}
function rgpd_qnative(string $id,array $b,string $issuer,?int $previous=null):array{
    global $db,$user;
    if(!rgpd_quote_valid_id($id)||!in_array($issuer,['potager','prestadmin'],true))throw new DomainException('invalid-request');
    $o=rgpd_quote_catalog()[$b['offer']??'']??null;
    if(!rgpd_quote_auto_allowed($b)||!$o||($o['potager']+$o['prestadmin'])!==$o['total'])throw new DomainException('invalid-offer');
    foreach(['name','company','email','address','zip','town','siren','cms','source'] as $k)if(!isset($b[$k])||!is_string($b[$k]))throw new DomainException('invalid-identity');
    if($b['name']===''||!filter_var($b['email'],FILTER_VALIDATE_EMAIL)||$b['address']===''||$b['zip']===''||$b['town']===''||($b['siren']!==''&&!preg_match('/^\d{9}$/D',$b['siren'])))throw new DomainException('invalid-identity');
    $ref=$id.'-'.strtoupper($issuer);$other=$issuer==='potager'?'Prestadmin':'Le Potager du Web';
    $db->begin();
    try{
        $p=rgpd_qproposal($ref);
        if(!$p){
            if($previous)throw new DomainException('proposal-missing');
            $s=rgpd_qcustomer($b);
            $p=new Propal($db);$p->socid=$s->id;$p->thirdparty=$s;$p->date=dol_now();
            $p->datep=$p->date;$p->duree_validite=getDolGlobalInt('PROPALE_VALIDITY_DURATION')?:30;
            $p->ref_ext=$ref;$p->ref_client=$id;
            $p->note_public="Devis complémentaire de ".$other." — ".$o['label'].". Référence commune : ".$id.". Montant total des deux prestations : ".number_format($o['total']/100,2,',',' ')." € TTC. Ce devis couvre uniquement la part de notre entreprise."."\n".rgpd_quote_deposit_terms($o[$issuer]);
            $p->note_private="Demande RGPD de pack à tarif fixe ; validation et envoi automatiques après préparation des deux devis. Contact : ".$b['name'].". Canal : ".$b['source'].". CMS : ".$b['cms'].".";
            if(!empty($b['followup']))$p->note_private.="\nIntérêt exprimé pour le suivi annuel (tarif commun ".number_format($o['followup']/100,2,',',' ')." €/an). Ventilation à confirmer : non inclus dans ce devis.";
            $desc=$o['label'].' RGPD — '.$o[$issuer.'_line'];
            if($issuer==='potager'&&$b['cms']==='WordPress'&&$b['offer']==='essentiel')$desc.=' Installation et configuration de Dendrila Privacy sur WordPress.';
            if($p->create($user,1)<=0)throw new RuntimeException('proposal-create');
            if($p->addline($desc,$o[$issuer]/100,1,0,0,0,0,0,'HT',0,0,1)<=0)throw new RuntimeException('proposal-line');
            $p=rgpd_qproposal($ref);
            if(!$p||(int)$p->status!==Propal::STATUS_DRAFT)throw new RuntimeException('proposal-draft');
        }
        if($previous&&$previous!==(int)$p->id)throw new DomainException('proposal-changed');
        $s=new Societe($db);
        if($s->fetch($p->socid)<=0||!rgpd_qcustomer_matches($s,$b)||
            (int)round((float)$p->total_ttc*100)!==$o[$issuer]||(int)round((float)$p->total_tva*100)!==0||
            (string)$p->ref_client!==$id)throw new DomainException('proposal-review');
        $db->commit();
        return ['state'=>'ready','proposal_id'=>(int)$p->id,'amount_cents'=>$o[$issuer],'updated'=>time()];
    }catch(Throwable $e){$db->rollback();throw $e;}
}

function rgpd_qpdf(string $id,array $b,string $issuer,int $previous):array{
    global $db,$user,$conf,$langs;
    $checked=rgpd_qnative($id,$b,$issuer,$previous);
    $p=rgpd_qproposal($id.'-'.strtoupper($issuer));
    $o=rgpd_quote_catalog()[$b['offer']];
    if(!$p||(int)$p->id!==$previous||!in_array((int)$p->status,[Propal::STATUS_DRAFT,Propal::STATUS_VALIDATED],true))throw new DomainException('proposal-status');
    $desc=$o['label'].' RGPD — '.$o[$issuer.'_line'];
    if($issuer==='potager'&&$b['cms']==='WordPress'&&$b['offer']==='essentiel')$desc.=' Installation et configuration de Dendrila Privacy sur WordPress.';
    if(count($p->lines)!==1)throw new DomainException('proposal-lines');
    $line=$p->lines[0];
    if(rgpd_qnorm(strip_tags((string)$line->desc))!==rgpd_qnorm($desc)||(float)$line->qty!==1.0||
        (int)round((float)$line->subprice*100)!==$o[$issuer]||(float)$line->tva_tx!==0.0||(float)$line->remise_percent!==0.0)throw new DomainException('proposal-lines');
    if(!str_contains((string)$p->note_public,rgpd_quote_deposit_terms($o[$issuer])))throw new DomainException('proposal-payment-terms-review');
    if((int)$p->status===Propal::STATUS_DRAFT&&$p->valid($user,1)<=0)throw new RuntimeException('proposal-validate');
    $p=rgpd_qproposal($id.'-'.strtoupper($issuer));
    if(!$p||(int)$p->status!==Propal::STATUS_VALIDATED||(int)$p->id!==$previous)throw new RuntimeException('proposal-validate-check');
    if($p->generateDocument(rgpd_quote_pdf_model($issuer),$langs)<1)throw new RuntimeException('proposal-pdf');
    $ref=dol_sanitizeFileName($p->ref);
    $root=realpath($conf->propal->multidir_output[$p->entity]);
    $pdf=realpath($root.'/'.$ref.'/'.$ref.'.pdf');
    if(!$root||!$pdf||!str_starts_with($pdf,$root.'/')||!is_file($pdf)||filesize($pdf)<100||filesize($pdf)>8388608||file_get_contents($pdf,false,null,0,5)!=='%PDF-')throw new RuntimeException('proposal-pdf-check');
    return array_replace($checked,['state'=>'pdf','pdf'=>$pdf,'pdf_sha256'=>hash_file('sha256',$pdf),'reference'=>(string)$p->ref,'updated'=>time()]);
}
