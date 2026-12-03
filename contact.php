<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
define('RGPD_QUOTE_BOOTSTRAP',true);
require_once __DIR__.'/includes/quote-runtime.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['ok' => false, 'message' => 'Méthode non autorisée.']);
}

// Petit contrôle d'origine : suffisant pour un formulaire sans action sensible.
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigin = rtrim((string)$config['site_url'], '/');
if ($origin !== '' && rtrim($origin, '/') !== $allowedOrigin) {
    respond(403, ['ok' => false, 'message' => 'Origine non autorisée.']);
}

// Honeypot
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(200, ['ok' => true]);
}

// Temps minimal de remplissage
$startedAt = (int)($_POST['started_at'] ?? 0);
$elapsedMs = (int)(microtime(true) * 1000) - $startedAt;
if ($startedAt <= 0 || $elapsedMs < 2500) {
    respond(429, ['ok' => false, 'message' => 'Envoi trop rapide. Merci de réessayer.']);
}

// Limitation simple par IP hachée, dans le dossier temporaire de PHP.
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$key = hash('sha256', $ip);
$rateFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rgpd_form_' . $key . '.json';
$now = time();
$windowStart = $now - 3600;
$events = [];

if (is_file($rateFile)) {
    $decoded = json_decode((string)@file_get_contents($rateFile), true);
    if (is_array($decoded)) {
        $events = array_values(array_filter($decoded, static fn($t) => is_int($t) && $t >= $windowStart));
    }
}

if (count($events) >= (int)$config['max_submissions_per_hour']) {
    respond(429, ['ok' => false, 'message' => 'Trop de demandes depuis cette connexion. Réessayez plus tard.']);
}

$events[] = $now;
@file_put_contents($rateFile, json_encode($events), LOCK_EX);

function clean(string $value, int $max = 2500): string {
    $value = trim(strip_tags($value));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max);
    }
    return substr($value, 0, $max);
}

$name = clean((string)($_POST['name'] ?? ''), 120);
$company = clean((string)($_POST['company'] ?? ''), 160);
$email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$phone = clean((string)($_POST['phone'] ?? ''), 40);
$message = clean((string)($_POST['message'] ?? ''), 2500);
$summary = clean((string)($_POST['summary'] ?? ''), 4500);
$recommendation = clean((string)($_POST['recommendation'] ?? ''), 120);
$source = strtolower(clean((string)($_POST['source'] ?? 'direct'), 30));
$privacyAck = (string)($_POST['privacy_ack'] ?? '') === '1';
$journeyMode = (string)($_POST['journey_mode'] ?? 'guide');

$allowedSources = ['prestadmin', 'potager', 'direct'];
if (!in_array($source, $allowedSources, true)) {
    $source = 'direct';
}

if ($journeyMode !== 'guide') {
    respond(422, ['ok' => false, 'message' => 'Ce formulaire est réservé aux demandes gratuites.']);
}
if (!$email) {
    respond(422, ['ok' => false, 'message' => 'Une adresse e-mail valide est nécessaire pour transmettre la demande.']);
}
if (strlen($summary) < 20 || $recommendation === '') {
    respond(422, ['ok' => false, 'message' => 'Complétez le questionnaire pour recevoir une recommandation.']);
}
// Le visiteur demande lui-même à être recontacté. La notice d'information
// est visible juste avant l'envoi ; aucun consentement marketing n'est demandé.

$quoteRequested=($_POST['quote_requested']??'')==='1';
$quoteRef=null;
$quoteFollowup=false;
if($quoteRequested){
    if($origin===''||rtrim($origin,'/')!==$allowedOrigin)respond(403,['ok'=>false,'message'=>'Origine non autorisée.']);
    $offer=rgpd_quote_recommend($_POST);
    $catalog=rgpd_quote_catalog();
    if(!isset($catalog[$offer??'']))respond(422,['ok'=>false,'message'=>'Ce parcours ne permet pas de préparer automatiquement les deux devis.']);
    $address=clean((string)($_POST['billing_address']??''),220);
    $zip=clean((string)($_POST['billing_postcode']??''),16);
    $town=clean((string)($_POST['billing_city']??''),120);
    $siren=preg_replace('/\s+/','',clean((string)($_POST['billing_siren']??''),14))??'';
    if($name===''||$address===''||!preg_match('/^\d{5}$/D',$zip)||$town===''||($siren!==''&&!preg_match('/^\d{9}$/D',$siren)))
        respond(422,['ok'=>false,'message'=>'Renseignez le nom, l’adresse en France, le code postal et la ville pour les devis. Le SIREN est facultatif.']);
    $quoteFollowup=($_POST['quote_followup']??'')==='1';
    $recommendation=$catalog[$offer]['label'].' '.($catalog[$offer]['total']/100).' €';
    $payload=['offer'=>$offer,'name'=>$name,'company'=>$company,'email'=>(string)$email,'address'=>$address,'zip'=>$zip,'town'=>$town,'siren'=>$siren,'cms'=>(string)$_POST['cms'],'source'=>$source,'followup'=>$quoteFollowup];
    try{
        $quoteRef=rgpd_quote_id((string)($_POST['quote_nonce']??''));
        $queued=rgpd_quote_enqueue($quoteRef,$payload);
        if(!$queued['created'])respond(200,['ok'=>true,'quote'=>true,'reference'=>$quoteRef,'message'=>'Votre demande de deux devis est déjà enregistrée.']);
    }catch(InvalidArgumentException|DomainException $e){
        respond(409,['ok'=>false,'message'=>'Cette demande ne peut pas être enregistrée à nouveau. Contactez-nous si vous souhaitez la modifier.']);
    }catch(Throwable $e){
        error_log('[RGPD] Quote queue unavailable');
        respond(503,['ok'=>false,'message'=>'La préparation des devis est temporairement indisponible. Réessayez ou envoyez une demande de contact sans devis.']);
    }
}else{
    // The simple guidance request remains email-only.
    $name='';$company='';$phone='';$message='';
}

$sourceLabel = match ($source) {
    'prestadmin' => 'PRESTADMIN',
    'potager' => 'POTAGER',
    default => 'DIRECT / COMMUN',
};

$primary = match ($source) {
    'prestadmin' => $config['prestadmin_email'],
    'potager' => $config['potager_email'],
    default => $config['potager_email'],
};

$secondary = match ($source) {
    'prestadmin' => $config['potager_email'],
    'potager' => $config['prestadmin_email'],
    default => $config['prestadmin_email'],
};

$subject = '[RGPD][Proposition][' . $sourceLabel . '] ' . $email . ' — ' . $recommendation;

$body = "Nouvelle demande depuis rgpd.lepotager.org\n\n";
$body .= "ORIGINE COMMERCIALE : {$sourceLabel}\n";
$body .= "INTERLOCUTEUR PRINCIPAL : " . ($source === 'prestadmin' ? 'Prestadmin' : ($source === 'potager' ? 'Le Potager du Web' : 'Commun')) . "\n";
$body .= "OBJET : demande gratuite de proposition, sans acompte ni commande.\n";
if($quoteRef!==null){
    $o=$catalog[$offer];
    $body.="RÉFÉRENCE COMMUNE DES DEVIS : ".$quoteRef."\n";
    $body.="Deux devis Dolibarr : Potager ".($o['potager']/100)." € ; Prestadmin ".($o['prestadmin']/100)." €. Envoi automatique des deux PDF après création et validation ; traitement manuel en cas d’anomalie.\n";
    $body.="Adresse de devis : ".$address.", ".$zip." ".$town."\n";
    if($siren!=='')$body.="SIREN : ".$siren."\n";
    if($quoteFollowup)$body.="Suivi annuel souhaité : ".($o['followup']/100)." €/an au total, ventilation à confirmer. Non inclus dans les deux devis automatiques.\n";
}
$body .= "RECOMMANDATION DU PARCOURS : " . $recommendation . "\n\n";
$body .= "CONTACT\n";
$body .= "Nom : {$name}\n";
$body .= "Structure : " . ($company !== '' ? $company : '—') . "\n";
$body .= "E-mail : {$email}\n";
$body .= "Téléphone : " . ($phone !== '' ? $phone : '—') . "\n\n";
$body .= "RÉSUMÉ DU DIAGNOSTIC\n{$summary}\n\n";
$body .= "MESSAGE LIBRE\n" . ($message !== '' ? $message : '—') . "\n\n";
$body .= $quoteRef!==null?"La demande de devis est transmise à une file privée pour préparation dans les deux Dolibarr.\n":"Le formulaire n'enregistre pas cette demande dans une base de données du site.\n";

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $config['from_name'] . ' <' . $config['from_email'] . '>',
    'Reply-To: ' . $email,
    'Cc: ' . $secondary,
    'X-Origin-Commerciale: ' . $sourceLabel,
];

$sent = @mail(
    $primary,
    '=?UTF-8?B?' . base64_encode($subject) . '?=',
    $body,
    implode("\r\n", $headers)
);

if (!$sent && $quoteRef!==null){
    error_log('[RGPD] Quote notification unavailable; request retained');
    respond(200,['ok'=>true,'quote'=>true,'reference'=>$quoteRef,'message'=>'Votre demande de deux devis est enregistrée. Les PDF vous seront envoyés par e-mail.']);
}
if (!$sent) {
    respond(500, [
        'ok' => false,
        'message' => 'Le serveur n’a pas pu envoyer le message. Vous pouvez écrire directement à contact@lepotager.org.'
    ]);
}

respond(200, $quoteRef!==null?['ok'=>true,'quote'=>true,'reference'=>$quoteRef,'message'=>'Votre demande de deux devis est enregistrée.']:['ok'=>true,'message'=>'Demande transmise.']);
