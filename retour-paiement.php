<?php
declare(strict_types=1);

define('RGPD_PAYMENT_BOOTSTRAP', true);
require_once __DIR__ . '/includes/payment-runtime.php';
require_once __DIR__ . '/includes/invoice-runtime.php';
require_once __DIR__ . '/includes/payment-finalize.php';
$siteConfig = require __DIR__ . '/config.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Referrer-Policy: no-referrer');

$id = trim((string)($_GET['d'] ?? ''));
$state = preg_replace('/[^a-f0-9]/', '', strtolower((string)($_GET['state'] ?? ''))) ?? '';
$record=[];$details=['kind'=>'error','label'=>'Référence invalide'];
try{
    if($state!=='')[$record,$details]=rgpd_verify_and_fulfill($id,$siteConfig,$state);
}catch(Throwable $e){
    error_log('[RGPD] Payment verification unavailable');
    if(rgpd_payment_valid_id($id)){
        $candidate=rgpd_payment_read($id);
        if($candidate&&$state!==''&&hash_equals((string)($candidate['return_state']??''),$state))$record=$candidate;
    }
    $details=['kind'=>'pending','label'=>'Vérification en cours'];
}
$provider=($record['provider']??'stancer')==='paypal'?'PayPal':'Stancer';
$resume=null;
if($provider==='PayPal'&&$record&&$details['kind']==='pending'){
    try{
        require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/product-paypal.php';
        $saved=(new LpwMerchantOrders(lpw_product_paypal_root().'/merchant-orders'))->findBusiness('live','rgpd',$id);
        if(lpw_product_paypal_enabled('rgpd')&&is_string($saved['approval_url']??null))$resume=$saved['approval_url'];
    }catch(Throwable $e){}
}

$title = $details['kind'] === 'success'
    ? 'Diagnostic réservé'
    : ($details['kind'] === 'pending' ? 'Paiement en cours de vérification' : 'Paiement non confirmé');

$message = $details['kind'] === 'success'
    ? 'Le paiement de 150 € est confirmé. Votre diagnostic personnalisé est enregistré et les informations du questionnaire ont été transmises pour traitement.'
    : ($details['kind'] === 'pending'
        ? 'Le prestataire de paiement ou votre banque finalise peut-être encore l’opération. Évitez de relancer immédiatement un second paiement.'
        : 'Aucun paiement confirmé n’est associé à ce retour.');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?=htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?> — RGPD au propre</title>
  <link rel="stylesheet" href="assets/style.css?v=4">
</head>
<body>
<main class="payment-page">
  <div class="shell">
    <section class="payment-card">
      <span class="payment-state <?=$details['kind']==='error'?'error':($details['kind']==='pending'?'pending':'')?>"><?=htmlspecialchars((string)$details['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></span>
      <h1><?=htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?>.</h1>
      <p><?=htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></p>
      <?php if ($record !== []): ?>
      <div class="payment-meta">
        <p>Référence : <strong><?=htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></strong></p>
        <p>Prestation : <strong>Diagnostic personnalisé RGPD</strong></p>
        <p>Moyen de paiement : <strong><?=htmlspecialchars($provider,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></strong></p>
        <p><?= $details['kind'] === 'success' ? 'Montant réglé' : 'Montant de la commande' ?> : <strong>150,00 €</strong></p>
        <p>Répartition prévue : <strong>75,00 € Prestadmin + 75,00 € Le Potager du Web</strong></p>
      </div>
      <?php if ($details['kind']==='success' && !empty($record['invoices']['potager']) && !empty($record['invoices']['prestadmin'])): ?>
      <div class="invoice-downloads">
        <strong>Téléchargez vos deux factures</strong>
        <p>Vos factures sont prêtes au format PDF. Téléchargez-les maintenant pour les conserver avec vos justificatifs.</p>
        <a class="button button-ghost" href="facture.php?d=<?=rawurlencode($id)?>&amp;state=<?=rawurlencode($state)?>&amp;issuer=potager">Télécharger la facture PDF · Le Potager du Web · 75 €</a>
        <a class="button button-ghost" href="facture.php?d=<?=rawurlencode($id)?>&amp;state=<?=rawurlencode($state)?>&amp;issuer=prestadmin">Télécharger la facture PDF · Prestadmin · 75 €</a>
      </div>
      <?php elseif ($details['kind'] === 'success'): ?>
      <p class="invoice-pending">Les deux factures de 75 € sont rattachées à cette commande et seront mises à disposition dès finalisation administrative.</p>
      <?php endif; ?>
      <?php endif; ?>
      <?php if($resume!==null):?><p><a class="button" href="<?=htmlspecialchars($resume,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>">Reprendre ce règlement</a></p><?php endif;?>
      <?php if($record&&$details['kind']==='pending'):?><p><a class="button button-ghost" href="?d=<?=rawurlencode($id)?>&amp;state=<?=rawurlencode($state)?>">Vérifier à nouveau</a></p><?php endif;?>
      <p><a class="button" href="./">Retour à RGPD au propre</a></p>
    </section>
  </div>
</main>
</body>
</html>
