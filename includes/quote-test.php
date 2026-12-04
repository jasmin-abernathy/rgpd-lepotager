<?php
declare(strict_types=1);
if(!defined('RGPD_QUOTE_BOOTSTRAP')){http_response_code(404);exit;}
require_once __DIR__.'/quote-runtime.php';
const RGPD_TEST_DIR='/home/sc1leja3715/private/rgpd-quote-tests';
const RGPD_TEST_RECIPIENT='jasmin@lepotager.org';
function rgpd_test_enqueue(string $id,array $answers):array{
    $offer=rgpd_quote_recommend($answers);
    if($offer===null)throw new InvalidArgumentException('questionnaire incomplet');
    if(!isset(rgpd_quote_catalog()[$offer])||($answers['quote_requested']??'')!=='1')return ['quote'=>false,'offer'=>$offer];
    if(!rgpd_quote_auto_allowed(['offer'=>$offer,'cms'=>$answers['cms']]))throw new DomainException('scope');
    if(trim((string)($answers['name']??''))===''||trim((string)($answers['billing_address']??''))===''||
        !preg_match('/^\d{5}$/D',(string)($answers['billing_postcode']??''))||trim((string)($answers['billing_city']??''))==='')throw new InvalidArgumentException('coordonnées de test incomplètes');
    rgpd_quote_dir(RGPD_TEST_DIR);$lock=rgpd_quote_lock($id,RGPD_TEST_DIR);
    try{
        $payload=['offer'=>$offer,'cms'=>$answers['cms'],'source'=>in_array($answers['source']??'',['potager','prestadmin','direct'],true)?$answers['source']:'direct','followup'=>($answers['quote_followup']??'')==='1',
            'name'=>'Client fictif – TEST','company'=>'Entreprise fictive – TEST','email'=>RGPD_TEST_RECIPIENT,'address'=>'1 rue du Test','zip'=>'57000','town'=>'Metz','siren'=>''];
        $fingerprint=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
        $old=rgpd_quote_read($id,RGPD_TEST_DIR);
        if($old){if(!hash_equals($old['fingerprint'],$fingerprint))throw new DomainException('changed-test');return ['quote'=>true,'id'=>$id];}
        rgpd_quote_write($id,['id'=>$id,'test'=>true,'fingerprint'=>$fingerprint,'created_at'=>time(),'payload'=>$payload,'issuers'=>['potager'=>['state'=>'pending'],'prestadmin'=>['state'=>'pending']]],RGPD_TEST_DIR);
        return ['quote'=>true,'id'=>$id];
    }finally{fclose($lock);}
}
