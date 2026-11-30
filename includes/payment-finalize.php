<?php
declare(strict_types=1);
if(!defined('RGPD_PAYMENT_BOOTSTRAP')){http_response_code(404);exit;}
require_once __DIR__.'/payment-runtime.php';
require_once __DIR__.'/invoice-runtime.php';

function rgpd_paypal_details(?array $receipt):array{
    if(($receipt['paid']??false)===true&&($receipt['status']??'')==='COMPLETED'
        &&($receipt['capture_status']??'')==='COMPLETED'&&is_string($receipt['capture_id']??null)
        &&is_int($receipt['paid_at']??null)&&$receipt['paid_at']>0)
        return ['kind'=>'success','label'=>'Paiement confirmé'];
    if(($receipt['status']??'')==='VOIDED'||in_array($receipt['capture_status']??'',['DECLINED','FAILED'],true))
        return ['kind'=>'error','label'=>'Paiement non abouti'];
    return ['kind'=>'pending','label'=>'Paiement en cours'];
}
function rgpd_verify_and_fulfill(string $id,array $siteConfig,?string $state=null):array{
    if(!rgpd_payment_valid_id($id))return [[],['kind'=>'error','label'=>'Référence invalide']];
    if($state===null&&PHP_SAPI!=='cli')throw new RuntimeException('Private reconciliation only');
    $lock=rgpd_payment_lock($id);
    try{
        $r=rgpd_payment_read($id);
        if(!$r||($state!==null&&($state===''||!hash_equals((string)($r['return_state']??''),$state))))
            return [[],['kind'=>'error','label'=>'Référence invalide']];
        $details=['kind'=>'pending','label'=>'Vérification en cours'];$paymentId='';$paidAt=time();
        if(($r['provider']??'stancer')==='paypal'){
            require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/product-paypal.php';
            if((int)$r['amount_cents']!==RGPD_PAYMENT_PRICE_CENTS)throw new RuntimeException('Amount mismatch');
            $v=lpw_product_paypal()->receipt('rgpd',$id,RGPD_PAYMENT_PRICE_CENTS);
            $details=rgpd_paypal_details($v);
            if($details['kind']==='success'){$paymentId=$v['capture_id'];$paidAt=$v['paid_at'];}
        }elseif(!empty($r['payment_intent_id'])){
            $intent=rgpd_payment_request('GET','/payment_intents/'.rawurlencode((string)$r['payment_intent_id']));
            if(($intent['id']??'')!==$r['payment_intent_id']||($intent['order_id']??'')!==$id
                ||(int)($intent['amount']??0)!==RGPD_PAYMENT_PRICE_CENTS||strtolower((string)($intent['currency']??''))!=='eur')
                throw new RuntimeException('Payment intent mismatch');
            $paymentId=(string)($intent['payment']??'');$payment=null;
            if(preg_match('/^paym_[A-Za-z0-9]{24}$/D',$paymentId)){
                $payment=rgpd_payment_request('GET','/payments/'.rawurlencode($paymentId));
                if(($payment['id']??'')!==$paymentId||($payment['payment_intent']??'')!==$intent['id']
                    ||($payment['order_id']??'')!==$id||(int)($payment['amount']??0)!==RGPD_PAYMENT_PRICE_CENTS
                    ||strtolower((string)($payment['currency']??''))!=='eur')throw new RuntimeException('Payment mismatch');
            }
            $details=rgpd_payment_status($intent,$payment);
            if($details['kind']==='success'&&$payment===null)$details=['kind'=>'pending','label'=>'Vérification en cours'];
        }
        if($details['kind']==='success'){
            $r['status']='paid';$r['payment_id']=$paymentId;$r['paid_at']=$r['paid_at']??$paidAt;
            rgpd_payment_write($id,$r);
            if(empty($r['invoices']['potager'])||empty($r['invoices']['prestadmin'])){
                try{$r['invoices']=rgpd_invoice_generate_pair($id,$r);$r['invoice_status']='generated';unset($r['invoice_error']);}
                catch(Throwable $e){$r['invoice_status']='pending_configuration';error_log('[RGPD] Invoice generation requires review');}
                rgpd_payment_write($id,$r);
            }
            if(empty($r['notification_attempted_at'])){
                $snapshot=$r;$r['notification_attempted_at']=time();rgpd_payment_write($id,$r);
                rgpd_payment_notify($siteConfig,$id,$snapshot);
            }
        }elseif($details['kind']==='error'&&($r['status']??'')!=='paid'){
            $r['status']='payment_failed';rgpd_payment_write($id,$r);
        }
        return [$r,$details];
    }finally{fclose($lock);}
}
