<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('RGPD_QUOTE_BOOTSTRAP')){http_response_code(404);exit;}
require_once __DIR__.'/quote-runtime.php';

/** Same commercial information for HTML and accessible text-only mail clients. */
function rgpd_quote_email_content(array $r,bool $test):array{
    $p=$r['payload'];$o=rgpd_quote_catalog()[$p['offer']];
    $money=static fn(int $c):string=>rgpd_quote_money($c);
    $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $label=$esc($o['label']);$id=$esc($r['id']);
    $potager=$money($o['potager']);$prestadmin=$money($o['prestadmin']);$total=$money($o['total']);
    $potagerDeposit=$money(rgpd_quote_deposit($o['potager']));$prestadminDeposit=$money(rgpd_quote_deposit($o['prestadmin']));
    $deposit=$money(rgpd_quote_deposit($o['potager'])+rgpd_quote_deposit($o['prestadmin']));
    $balance=$money($o['total']-rgpd_quote_deposit($o['potager'])-rgpd_quote_deposit($o['prestadmin']));
    $pct=RGPD_QUOTE_DEPOSIT_PERCENT;
    $testNotice=$test?'<tr><td style="padding:12px 24px;background-color:#fff3dc;color:#744b15;font-size:13px;font-weight:bold;">MODE TEST — documents fictifs, sans valeur commerciale.</td></tr>':'';
    $followupPlain=!empty($p['followup'])?"\nVotre demande de suivi annuel sera étudiée séparément ; elle n'est pas comprise dans ces devis.\n":"";
    $followupHtml=!empty($p['followup'])?'<p style="margin:18px 0 0;padding:14px;background-color:#f5f7f4;color:#34443a;border-left:3px solid #3f6d55;">Votre demande de suivi annuel sera étudiée séparément. Elle n’est pas comprise dans ces deux devis.</p>':'';
    $plain=($test?"MODE TEST — documents fictifs, sans valeur commerciale.\n\n":"")."Bonjour,\n\nMerci pour votre demande. Vous trouverez en pièces jointes vos deux devis RGPD pour le ".$o['label'].".\n\n";
    $plain.="RÉCAPITULATIF\nLe Potager du Web : ".$potager." TTC (acompte : ".$potagerDeposit.")\nPrestadmin57 : ".$prestadmin." TTC (acompte : ".$prestadminDeposit.")\nTotal des deux prestations : ".$total." TTC\n\n";
    $plain.="LA SUITE\n1. Consultez les deux PDF joints à ce message.\n2. Si les prestations vous conviennent, signez chacun des devis.\n3. Réglez à chaque prestataire l’acompte de ".$pct." % de son devis, soit ".$deposit." au total. Solde restant : ".$balance.", selon les modalités de la prestation.\n\n";
    $plain.="Rien à payer maintenant. La demande de devis est gratuite et sans engagement. Chaque entreprise établit son propre devis pour sa prestation.\n".$followupPlain."\nUne question ou besoin d’un ajustement ? Répondez directement à ce message.\n\nÀ bientôt,\nLe Potager du Web et Prestadmin57\nhttps://rgpd.lepotager.org\n\nRéférence de votre demande : ".$r['id']."\n";
    // Email-safe table layout, inline styling, no external images or tracking.
    // Avoid fixed widths inside the mobile container; the text variant is always available.
    $html=<<<HTML
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>Vos devis RGPD</title></head>
<body style="margin:0;padding:0;background-color:#f5f7f4;color:#1d2520;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.55;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f5f7f4" style="background-color:#f5f7f4;"><tr><td align="center" style="padding:20px 10px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #d7ded9;border-radius:12px;border-collapse:separate;overflow:hidden;text-align:left;">
<tr><td bgcolor="#274b3a" style="padding:23px 24px;background-color:#274b3a;color:#ffffff;">
<p style="margin:0 0 9px;font-size:13px;letter-spacing:1px;font-weight:bold;color:#e6eee8;">RGPD AU PROPRE</p>
<h1 style="margin:0;font-size:26px;line-height:1.25;font-weight:bold;color:#ffffff;">Vos devis sont prêts !</h1>
<p style="margin:7px 0 0;font-size:16px;color:#ffffff;">{$label}</p>
</td></tr>
{$testNotice}
<tr><td style="padding:24px;color:#1d2520;font-size:16px;line-height:1.55;">
<p style="margin:0 0 12px;">Bonjour,</p>
<p style="margin:0 0 22px;">Merci pour votre demande. Vous trouverez en pièces jointes vos deux devis pour votre accompagnement RGPD.</p>
<h2 style="margin:0 0 12px;color:#274b3a;font-size:19px;line-height:1.3;">Votre accompagnement</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border:1px solid #d7ded9;border-radius:8px;border-collapse:separate;">
<tr><td valign="top" style="padding:14px 12px;border-left:4px solid #274b3a;border-bottom:1px solid #d7ded9;">
<p style="margin:0;color:#274b3a;font-weight:bold;font-size:15px;">Le Potager du Web</p>
<p style="margin:3px 0 0;color:#526058;font-size:13px;line-height:1.4;">Conformité technique</p></td>
<td align="right" valign="top" style="padding:14px 12px 14px 4px;border-bottom:1px solid #d7ded9;white-space:nowrap;">
<p style="margin:0;color:#1d2520;font-weight:bold;font-size:17px;">{$potager}</p><p style="margin:4px 0 0;color:#526058;font-size:12px;">Acompte : {$potagerDeposit}</p></td></tr>
<tr><td valign="top" style="padding:14px 12px;border-left:4px solid #9d2941;">
<p style="margin:0;color:#7f1f34;font-weight:bold;font-size:15px;">Prestadmin57</p>
<p style="margin:3px 0 0;color:#526058;font-size:13px;line-height:1.4;">Conformité administrative</p></td>
<td align="right" valign="top" style="padding:14px 12px 14px 4px;white-space:nowrap;">
<p style="margin:0;color:#1d2520;font-weight:bold;font-size:17px;">{$prestadmin}</p><p style="margin:4px 0 0;color:#526058;font-size:12px;">Acompte : {$prestadminDeposit}</p></td></tr>
<tr><td bgcolor="#e6eee8" style="padding:14px 12px;background-color:#e6eee8;color:#274b3a;font-weight:bold;">Total TTC</td>
<td bgcolor="#e6eee8" align="right" style="padding:14px 12px;background-color:#e6eee8;color:#274b3a;font-size:20px;font-weight:bold;white-space:nowrap;">{$total}</td></tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;width:100%;border:1px solid #d7ded9;border-radius:8px;background-color:#f5f7f4;"><tr><td style="padding:15px;color:#1d2520;">
<p style="margin:0;font-size:14px;color:#274b3a;font-weight:bold;">À régler uniquement à la signature ({$pct} %)</p>
<p style="margin:4px 0 5px;font-size:24px;font-weight:bold;color:#274b3a;">{$deposit}</p>
<p style="margin:0;font-size:14px;color:#526058;">Solde restant : {$balance}, selon les modalités de la prestation. Chaque acompte est versé au prestataire concerné.</p>
</td></tr></table>
<p style="margin:16px 0 22px;font-size:14px;color:#34443a;"><strong>Rien à payer maintenant.</strong> Votre demande est gratuite et sans engagement. Chaque entreprise établit son propre devis pour sa prestation.</p>
<h2 style="margin:0 0 12px;color:#274b3a;font-size:19px;line-height:1.3;">Et maintenant ?</h2>
<ol style="margin:0 0 18px;padding-left:23px;color:#1d2520;">
<li style="margin-bottom:8px;">Consultez les deux PDF joints à ce message.</li>
<li style="margin-bottom:8px;">Si les prestations vous conviennent, signez chacun des devis.</li>
<li style="margin-bottom:0;">Réglez à chaque prestataire l’acompte indiqué sur son devis.</li>
</ol>
{$followupHtml}
<p style="margin:22px 0 16px;">Une question ou besoin d’un ajustement ? Répondez directement à ce message, nous vous répondrons avec plaisir.</p>
<p style="margin:0;">À bientôt,<br><strong>Le Potager du Web et Prestadmin57</strong></p>
</td></tr>
<tr><td bgcolor="#f5f7f4" style="padding:18px 24px;background-color:#f5f7f4;color:#526058;border-top:1px solid #d7ded9;font-size:12px;line-height:1.5;">
<a href="https://rgpd.lepotager.org" style="color:#274b3a;text-decoration:underline;font-weight:bold;">rgpd.lepotager.org</a>
<p style="margin:8px 0 0;">Référence de votre demande :<br><span style="overflow-wrap:anywhere;word-break:break-all;">{$id}</span></p>
</td></tr></table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
    return [$plain,$html];
}
