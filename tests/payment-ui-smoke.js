const assert = require('node:assert/strict');
const fs = require('node:fs');
const css = fs.readFileSync('assets/style.css', 'utf8');
const js = fs.readFileSync('assets/app.js', 'utf8');
const html = fs.readFileSync('index.part05.php', 'utf8');
assert.match(css, /\[hidden\]\s*\{\s*display:\s*none\s*!important\s*\}/, 'hidden controls must stay hidden even with .button display:flex');
assert.match(html, /id="payDiagnostic"[^>]*type="button"[^>]*hidden/, 'payment button must be initially hidden');
assert.match(js, /payDiagnostic\.hidden\s*=\s*!checkoutAvailable\s*\|\|\s*!direct\s*\|\|\s*!finalStep/, 'payment button must be visible on final step only');
assert.match(js, /status\.textContent = 'Redirection vers le paiement sécurisé…'/, 'click must display progress');
assert.match(js, /return paymentError\('Complétez votre adresse de facturation/, 'failed billing validation must explain why');
assert.match(js, /HTMLFormElement\.prototype\.submit\.call\(paymentForm\)/, 'payment must use native form submission');
assert.match(html, /assets\/app\.js\?v=20261204-acompte1/, 'script cache version must change');
console.log('Payment UI visibility, feedback, and checkout submission guards OK');

const page = fs.readFileSync('index.part01.php', 'utf8');
const offers = fs.readFileSync('index.part02.php', 'utf8');
const modal = fs.readFileSync('index.part03.php', 'utf8');
const paymentPhp = fs.readFileSync('paiement.php', 'utf8');
assert.match(page, /js-open-diagnostic" data-journey="guide"/, 'guided path on landing page');
assert.match(page, /js-open-diagnostic" data-journey="direct"/, 'direct booking on landing page');
assert.match(offers, /data-journey="direct"/, '150 EUR plan must open direct checkout');
assert.match(modal, /name="journey_mode"/, 'journey mode explicitly represented in form');
assert.match(js, /showStep\(direct \? steps\.length - 1 : 0\)/, 'direct mode skips questionnaire');
assert.match(js, /next\.hidden = direct \|\| finalStep/, 'continue hidden on final step and direct mode');
assert.match(js, /submit\.hidden = direct \|\| !finalStep/, 'free inquiry unavailable in direct booking');
assert.match(js, /wizardActions\.hidden = true/, 'hide actions when payment begins');
assert.match(js, /switchJourney\.hidden = true/, 'hide mode switch when payment begins');
assert.match(paymentPhp, /\$journeyMode === 'direct'/, 'backend supports direct booking without fabricated questionnaire');
assert.match(page, /assets\/style\.css\?v=20261130-paypal1/, 'new stylesheet version busts cache');

const server = fs.readFileSync('contact.php', 'utf8');
assert.match(html, /id="paidDetails" hidden/, 'paid-only fields hidden from free form');
assert.match(html, /id="freePrivacyNotice"/, 'free-form information notice visible');
assert.match(js, /submit\.textContent = quote \?/, 'guided CTA describes two-quote request');
assert.match(js, /data\.delete\(name\)/, 'only questionnaire information sent with free request');
assert.match(server, /if \(!\$email\)/, 'email is the only necessary contact detail for a free inquiry');
assert.match(server, /strlen\(\$summary\) < 20/, 'free requests require questionnaire results');
assert.match(server, /Reply-To: ' \. \$email/, 'email-only reply-to header');

const cssMobile = css.slice(css.indexOf('Mobile: modal déroulante'));
assert.match(cssMobile, /@media \(max-width: 700px\), \(max-height: 480px\)/, 'portrait and landscape must be covered');
assert.match(cssMobile, /overflow-y:auto/, 'mobile dialog scrolls internally');
assert.match(cssMobile, /-webkit-overflow-scrolling:touch/, 'iOS supports touch scrolling');
assert.match(cssMobile, /overscroll-behavior:contain/, 'mobile dialog owns scroll gestures');
assert.match(cssMobile, /\.modal \.wizard-actions\s*\{[\s\S]*?position:sticky/, 'mobile actions remain accessible');
assert.match(cssMobile, /\.modal \.wizard-close\s*\{[\s\S]*?position:sticky/, 'mobile close control remains accessible');
assert.match(js, /visualViewport\?\.addEventListener\('resize', syncModalViewport\)/, 'dialog responds to keyboard height');
assert.match(js, /wizard\.scrollTop = 0/, 'steps open from top of scroll container');
assert.match(page, /assets\/style\.css\?v=20261130-paypal1/, 'the corrected CSS bypasses old mobile cache');


// Commercial scope and provider availability are decided on the server.
assert.match(html, /id="rgpdCheckoutAvailable"/, 'server exposes actual checkout availability');
assert.match(js, /if \(!checkoutAvailable \|\| paymentRedirecting \|\| current !== steps\.length - 1\) return;/, 'unavailable or duplicate checkout cannot start');
assert.match(html, /name="payment_provider" value="paypal" checked/, 'PayPal selected when available');
assert.match(page, /lpw_product_paypal_enabled\('rgpd'\)/, 'PayPal uses shared production policy');
assert.match(page, /lpw_stancer_new_checkout_allowed\(\)/, 'Stancer choice obeys shared restriction');
assert.match(paymentPhp, /if\(\$provider==='stancer'&&!lpw_stancer_new_checkout_allowed\(\)\)/, 'disabled Stancer refused server-side');
assert.match(paymentPhp, /if\(!lpw_product_paypal_enabled\('rgpd'\)\)/, 'disabled PayPal refused server-side');
assert.match(paymentPhp, /!== 'diagnostic-personnalise'/, 'unapproved service cannot be charged');
assert.match(js, /data\.set\('service', 'diagnostic-personnalise'\)/, 'only diagnostic direct payment');
console.log('Provider policy, duplicate prevention and commercial scope guards OK');


assert.match(html, /name="quote_requested" id="quoteRequested" value="1" checked/, 'explicit quote request for packs');
assert.match(js, /const pack = journeyMode === 'guide' && \['Pack Essentiel 690 €','Pack Complet 990 €'\]\.includes\(r.code\)/, 'diagnostic remains separate');
assert.match(js, /450 € · Prestadmin : 240 € · Total : 690 €/, 'essential split');
assert.match(js, /650 € · Prestadmin : 340 € · Total : 990 €/, 'complete split');
assert.match(js, /payload\.set\('quote_nonce',form\.dataset\.quoteNonce\)/, 'quote retry uses a stable nonce');
assert.match(js, /if\(wantsQuote\)/, 'only quote requests send billing identity');
assert.match(server, /rgpd_quote_recommend\(\$_POST\)/, 'server recomputes quote recommendation');
assert.match(server, /rgpd_quote_enqueue\(\$quoteRef,\$payload\)/, 'quote queue used');
console.log('Quote UI and server routing guards OK');

assert.match(js, /Acompte à la signature \(20 %\) : 130 € \+ 68 €, soit 198 €/);
assert.match(js, /Acompte à la signature \(20 %\) : 90 € \+ 48 €, soit 138 €/);
