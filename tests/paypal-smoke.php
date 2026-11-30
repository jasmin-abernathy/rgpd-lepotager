<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('RGPD_PAYMENT_BOOTSTRAP',true);require __DIR__.'/../includes/payment-finalize.php';
$valid=['paid'=>true,'status'=>'COMPLETED','capture_status'=>'COMPLETED','capture_id'=>'CAP','paid_at'=>time()];
if(rgpd_paypal_details($valid)['kind']!=='success')throw new RuntimeException('Valid receipt rejected');
foreach([null,['paid'=>false,'status'=>'APPROVED'],array_replace($valid,['capture_status'=>'PENDING']),array_replace($valid,['paid_at'=>null])] as $x)
 if(rgpd_paypal_details($x)['kind']==='success')throw new RuntimeException('Unconfirmed receipt accepted');
if(rgpd_paypal_details(['status'=>'VOIDED'])['kind']!=='error')throw new RuntimeException('Voided receipt');
echo "RGPD verified PayPal receipt checks OK\n";
