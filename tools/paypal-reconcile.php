<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('RGPD_PAYMENT_BOOTSTRAP',true);
require __DIR__.'/../includes/payment-finalize.php';
$mode=$argv[1]??'check';if(!in_array($mode,['check','run'],true))throw new InvalidArgumentException('Use check or run');
$config=require __DIR__.'/../config.php';
$n=0;$paid=0;$errors=0;
foreach(glob(RGPD_PAYMENT_STORAGE.'/RGPD-*.json')?:[] as $f){
    $id=basename($f,'.json');if(!rgpd_payment_valid_id($id))continue;
    $r=rgpd_payment_read($id);
    if(($r['provider']??'')!=='paypal'||(($r['status']??'')==='paid'&&!empty($r['invoices']['potager'])&&!empty($r['invoices']['prestadmin'])&&!empty($r['notification_attempted_at']))||($r['status']??'')==='payment_failed')continue;
    ++$n;
    if($mode==='run')try{[, $d]=rgpd_verify_and_fulfill($id,$config);if($d['kind']==='success')++$paid;}catch(Throwable $e){++$errors;error_log('[RGPD] PayPal dossier pending review');}
}
echo json_encode(['mode'=>$mode,'pending'=>$n,'confirmed'=>$paid,'errors'=>$errors]).PHP_EOL;if($errors)exit(1);
