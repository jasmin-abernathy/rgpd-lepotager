<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/includes/site-header.php';
$rgpdPaypal=false;$rgpdStancer=false;
try{
    require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/product-paypal.php';
    require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/checkout-policy.php';
    $rgpdPaypal=lpw_product_paypal_enabled('rgpd');$rgpdStancer=lpw_stancer_new_checkout_allowed();
}catch(Throwable $e){}
$rgpdTestMode=defined('RGPD_ADMIN_TEST_MODE')&&RGPD_ADMIN_TEST_MODE===true;
if($rgpdTestMode){$rgpdPaypal=false;$rgpdStancer=false;}
$rgpdCheckout=$rgpdPaypal||$rgpdStancer;

$allowedRefs = ['prestadmin', 'potager', 'direct'];
$ref = strtolower((string)($_GET['ref'] ?? 'direct'));
if (!in_array($ref, $allowedRefs, true)) {
    $ref = 'direct';
}

$origin = [
    'prestadmin' => [
        'label' => 'Prestadmin',
        'person' => 'Camille',
        'note' => 'Camille reste votre interlocutrice commerciale principale pour cette demande.',
    ],
    'potager' => [
        'label' => 'Le Potager du Web',
        'person' => 'Jasmin',
        'note' => 'Jasmin reste votre interlocuteur commercial principal pour cette demande.',
    ],
    'direct' => [
        'label' => 'accès direct',
        'person' => 'l’équipe',
        'note' => 'Votre demande sera lue par les deux partenaires puis répartie selon le besoin.',
    ],
][$ref];

$comparateurHref = 'comparateur/' . ($ref === 'direct' ? '' : '?ref=' . rawurlencode($ref));

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()");
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Diagnostic RGPD pour TPE, PME et associations — Prestadmin × Le Potager</title>
    <meta name="description" content="Diagnostic et accompagnement RGPD pour TPE, PME et associations : organisation, documents, formulaires et traceurs. Prestadmin × Le Potager du Web.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Diagnostic RGPD pour les petites structures">
    <meta property="og:description" content="Faites le point sur vos obligations RGPD : organisation, site web, formulaires et traceurs avec Prestadmin et Le Potager du Web.">
    <meta property="og:url" content="https://rgpd.lepotager.org/">
    <link rel="canonical" href="https://rgpd.lepotager.org/">
    <meta name="theme-color" content="#274b3a">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/style.css?v=20261130-paypal1">
    <link rel="stylesheet" href="assets/themes.css?v=21">
    <link rel="stylesheet" href="assets/theme-contrast-fix.css?v=1">
    <link rel="stylesheet" href="assets/site-header.css?v=2">
<link rel="stylesheet" href="/assets/accessibility.css?v=2">
<script defer src="/assets/accessibility.js?v=2"></script>
</head>
<body class="theme-<?= e($ref) ?>" data-ref="<?= e($ref) ?>">
<a class="skip-link" href="#main">Aller au contenu</a>

<?php rgpd_render_header($ref, 'home', true); ?>

<main id="main">
<?php if($rgpdTestMode):?><div class="shell" style="padding:1rem;border:2px solid #a36900;margin-top:1rem" role="status"><strong>MODE TEST ADMINISTRATEUR — aucun paiement, aucun devis réel.</strong><p>Les documents fictifs sont envoyés uniquement à <?=e(RGPD_TEST_RECIPIENT)?>. <a href="test-devis.php?exit=1">Quitter le mode test</a>.</p><button class="button js-open-diagnostic" data-journey="guide" type="button">Tester le questionnaire</button></div><?php endif;?>
    <section class="hero">
        <div class="shell hero-grid">
            <div>
                <div class="ref-theme-badge" aria-label="Version affichée">
                    <span class="ref-theme-dot" aria-hidden="true"></span>
                    <?php if ($ref === 'prestadmin'): ?>
                        Version Prestadmin
                    <?php elseif ($ref === 'potager'): ?>
                        Version Le Potager
                    <?php else: ?>
                        Version commune
                    <?php endif; ?>
                </div>
                <p class="eyebrow">RGPD · site web · organisation</p>
                <h1>Mettre vos données au propre, sans transformer votre activité en usine à procédures.</h1>
                <p class="lead">
                    <a class="provider-link admin-link" href="https://www.prestadmin57.fr" target="_blank" rel="noopener noreferrer">Prestadmin</a> remet de l’ordre dans les documents, procédures et échéances.
                    <a class="provider-link potager-link" href="https://www.lepotager.org" target="_blank" rel="noopener noreferrer">Le Potager du Web</a> vérifie ce qui se passe réellement côté site, formulaires et outils numériques.
                    <a class="provider-link potager-link" href="https://wordpress.org/plugins/dendrila-privacy/" target="_blank" rel="noopener noreferrer">Dendrila Privacy</a> est l’extension WordPress publique utilisée pour analyser les traceurs et services tiers, aider à maintenir la documentation vie privée et, si vous l’activez, gérer le consentement. Les résultats d’audit restent dans WordPress par défaut et les recherches d’organisation externes ne partent qu’à la demande de l’administrateur. Des outils SPIP et Grav distincts restent en développement et ne sont pas présentés comme des versions de production équivalentes.
                </p>
                <div class="hero-actions">
                    <button class="button js-open-diagnostic" data-journey="guide" type="button">Être conseillé sur mon forfait · gratuit</button>
                    <?php if($rgpdCheckout):?><button class="button button-ghost js-open-diagnostic" data-journey="direct" type="button">Réserver le diagnostic · 150 €</button><?php endif;?>
                </div>
                <p class="microcopy"><?php if($rgpdCheckout):?>Deux possibilités : répondre à quelques questions pour recevoir une orientation sans payer, ou réserver directement un diagnostic personnalisé à 150 €.<?php else:?>Répondez à quelques questions pour recevoir une orientation sans payer. La réservation en ligne du diagnostic personnalisé à 150 € est temporairement suspendue.<?php endif;?> <a href="#offres">Voir les offres et leurs contenus</a>. Aucune donnée transmise avant votre validation.</p>
            </div>

            <aside class="origin-card dual-card" aria-label="Répartition de l'accompagnement">
                <?php if ($ref === 'prestadmin'): ?>
                    <a class="pill origin-provider-pill" href="https://www.prestadmin57.fr" target="_blank" rel="noopener noreferrer">Entrée : Prestadmin ↗</a>
                <?php elseif ($ref === 'potager'): ?>
                    <a class="pill origin-provider-pill" href="https://www.lepotager.org" target="_blank" rel="noopener noreferrer">Entrée : Le Potager du Web ↗</a>
                <?php else: ?>
                    <span class="pill">Entrée : accès commun</span>
                <?php endif; ?>
                <h2>Un seul parcours.<br>Deux métiers.</h2>
                <p><?= e($origin['note']) ?></p>
                <div class="dual-role dual-role-admin">
                    <a href="https://www.prestadmin57.fr" target="_blank" rel="noopener noreferrer">Prestadmin ↗</a>
                    <span>organisation · registre · procédures · suivi documentaire</span>
                </div>