<?php
declare(strict_types=1);
define('RGPD_QUOTE_BOOTSTRAP',true);
require __DIR__.'/includes/quote-test.php';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
ini_set('session.use_strict_mode','1');
session_name('RGPDADMINTEST');
session_set_cookie_params(['lifetime'=>0,'path'=>'/test-devis.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if(!isset($_SESSION['rgpd_test_csrf']))$_SESSION['rgpd_test_csrf']=bin2hex(random_bytes(32));
$auth=($_SESSION['rgpd_test_until']??0)>time();
$method=$_SERVER['REQUEST_METHOD']??'GET';
$action=(string)($_POST['test_action']??'');
$config=require __DIR__.'/config.php';
function test_json(int $status,array $response):never{http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($response,JSON_UNESCAPED_UNICODE);exit;}
if($action==='quote'){
    if($method!=='POST'||!$auth||!hash_equals($_SESSION['rgpd_test_csrf'],(string)($_POST['test_csrf']??'')))test_json(403,['ok'=>false,'message'=>'Session de test expirée. Rouvrez la page de test.']);
    if(($_POST['journey_mode']??'')!=='guide'||($_POST['email']??'')!==RGPD_TEST_RECIPIENT||trim((string)($_POST['website']??''))!=='')test_json(422,['ok'=>false,'message'=>'Demande de test invalide.']);
    if(!isset($_SESSION['rgpd_test_requests']))$_SESSION['rgpd_test_requests']=[];
    $_SESSION['rgpd_test_requests']=array_values(array_filter($_SESSION['rgpd_test_requests'],static fn($t)=>$t>time()-3600));
    if(count($_SESSION['rgpd_test_requests'])>=10)test_json(429,['ok'=>false,'message'=>'Limite de 10 tests par heure atteinte.']);
    try{
        $id=rgpd_quote_id((string)($_POST['quote_nonce']??bin2hex(random_bytes(24))));
        $r=rgpd_test_enqueue($id,$_POST);$_SESSION['rgpd_test_requests'][]=time();
        test_json(200,['ok'=>true,'test'=>true,'quote'=>$r['quote'],'reference'=>$r['id']??null]);
    }catch(InvalidArgumentException|DomainException $e){test_json(422,['ok'=>false,'message'=>'Vérifiez les réponses et les coordonnées fictives.']);}
    catch(Throwable $e){error_log('[RGPD test] enqueue failed');test_json(503,['ok'=>false,'message'=>'Le stockage de test est indisponible.']);}
}
if(isset($_GET['exit'])){
    // GET only returns to the login page; revoke the test session.
    $_SESSION=[];session_destroy();header('Location: /test-devis.php',true,303);exit;
}
$notice='';
if($method==='POST'){
    if(!hash_equals($_SESSION['rgpd_test_csrf'],(string)($_POST['test_csrf']??''))){http_response_code(403);exit('Demande invalide.');}
    if($action==='code'){
        try{
            rgpd_quote_dir(RGPD_TEST_DIR);$lock=fopen(RGPD_TEST_DIR.'/auth-rate.lock','c');chmod(RGPD_TEST_DIR.'/auth-rate.lock',0600);
            if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('lock');
            try{
                $path=RGPD_TEST_DIR.'/auth-rate.json';$times=is_file($path)?json_decode(file_get_contents($path),true):[];
                $times=array_values(array_filter(is_array($times)?$times:[],static fn($t)=>is_int($t)&&$t>time()-3600));
                if(count($times)>=5||($times&&max($times)>time()-60))throw new DomainException('rate');
                $times[]=time();file_put_contents($path,json_encode($times),LOCK_EX);chmod($path,0600);
            }finally{fclose($lock);}
            $code=(string)random_int(10000000,99999999);
            $_SESSION['rgpd_test_code_hash']=password_hash($code,PASSWORD_DEFAULT);
            $_SESSION['rgpd_test_code_until']=time()+900;$_SESSION['rgpd_test_attempts']=0;
            if(!mail(RGPD_TEST_RECIPIENT,'Code de connexion au mode test RGPD',"Code : ".$code."\nValable 15 minutes.\nhttps://rgpd.lepotager.org/test-devis.php","From: RGPD au propre <".$config['from_email'].">\r\nContent-Type: text/plain; charset=UTF-8")){
                unset($_SESSION['rgpd_test_code_hash']);throw new RuntimeException('mail');
            }
            $notice='Le code a été transmis au serveur de messagerie.';
        }catch(DomainException $e){$notice='Patientez avant de demander un nouveau code.';}
        catch(Throwable $e){$notice='Envoi momentanément indisponible.';}
    }elseif($action==='verify'){
        $_SESSION['rgpd_test_attempts']=($_SESSION['rgpd_test_attempts']??0)+1;
        if(($_SESSION['rgpd_test_code_until']??0)>time()&&$_SESSION['rgpd_test_attempts']<=5&&password_verify((string)($_POST['code']??''),$_SESSION['rgpd_test_code_hash']??'')){
            session_regenerate_id(true);$_SESSION=['rgpd_test_until'=>time()+3600,'rgpd_test_csrf'=>bin2hex(random_bytes(32))];header('Location: /test-devis.php#diagnostic',true,303);exit;
        }
        $notice='Code incorrect ou expiré.';
        if($_SESSION['rgpd_test_attempts']>=5)unset($_SESSION['rgpd_test_code_hash']);
    }
}
if($auth){define('RGPD_ADMIN_TEST_MODE',true);require __DIR__.'/index.php';exit;}
function te(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Mode test RGPD — accès privé</title><link rel="stylesheet" href="/assets/style.css"></head><body><main class="shell" style="max-width:34rem;padding:3rem 1rem"><h1>Mode test RGPD</h1><p>Accès administrateur. Aucun paiement ni devis réel. Le code est envoyé uniquement à l'adresse professionnelle autorisée.</p><?php if($notice!==''):?><p role="status"><?=te($notice)?></p><?php endif;?><form method="post"><input type="hidden" name="test_action" value="code"><input type="hidden" name="test_csrf" value="<?=te($_SESSION['rgpd_test_csrf'])?>"><button class="button" type="submit">Recevoir un code de connexion</button></form><hr><form method="post"><input type="hidden" name="test_action" value="verify"><input type="hidden" name="test_csrf" value="<?=te($_SESSION['rgpd_test_csrf'])?>"><label>Code reçu par e-mail<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" maxlength="8" required></label><p><button class="button" type="submit">Accéder au mode test</button></p></form><a href="/">Retour au site public</a></main></body></html>
