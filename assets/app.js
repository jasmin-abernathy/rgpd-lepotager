
(() => {
  const modal = document.getElementById('diagnosticModal');
  const wizard = modal?.querySelector('.wizard');
  const form = document.getElementById('diagnosticForm');
  if (!modal || !form) return;

  const steps = [...form.querySelectorAll('.wizard-step')];
  const openButtons = [...document.querySelectorAll('.js-open-diagnostic')];
  const closeButtons = [...document.querySelectorAll('.js-close-diagnostic')];
  const next = document.getElementById('nextStep');
  const prev = document.getElementById('prevStep');
  const submit = document.getElementById('submitForm');
  const payDiagnostic = document.getElementById('payDiagnostic');
  const wizardActions = document.getElementById('wizardActions');
  const journeyModeField = document.getElementById('journeyMode');
  const journeyHint = document.getElementById('journeyHint');
  const wizardCounter = document.getElementById('wizardCounter');
  const wizardProgress = document.getElementById('wizardProgress');
  const paidDetails = document.getElementById('paidDetails');
  const quoteOption = document.getElementById('quoteOption');
  const quoteRequested = document.getElementById('quoteRequested');
  const quoteSplit = document.getElementById('quoteSplit');
  const quoteFollowupOption = document.getElementById('quoteFollowupOption');
  const quoteFollowupLabel = document.getElementById('quoteFollowupLabel');
  const billingFieldsHelp = document.getElementById('billingFieldsHelp');
  const paidPrivacy = document.getElementById('paidPrivacy');
  const paidNote = document.getElementById('paidNote');
  const freePrivacyNotice = document.getElementById('freePrivacyNotice');
  const wizardTitle = document.getElementById('wizardTitle');
  const switchJourney = document.getElementById('switchJourney');
  const finalStepHeading = document.getElementById('finalStepHeading');
  const finalStepHelp = document.getElementById('finalStepHelp');
  const stepNumber = document.getElementById('stepNumber');
  const progressBar = document.getElementById('progressBar');
  const resultCard = document.getElementById('resultCard');
  const recommendationField = document.getElementById('recommendationField');
  const summaryField = document.getElementById('summaryField');
  const status = document.getElementById('formStatus');
  const startedAt = document.getElementById('startedAt');

  let current = 0;
  let lastFocused = null;
  let journeyMode = 'guide';
  let paymentRedirecting = false;
  let quoteSubmitted = false;
  const checkoutAvailable=document.getElementById('rgpdCheckoutAvailable')?.value==='1';

  function syncModalViewport() {
    if (modal.hidden) return;
    // Android/iOS: 100dvh seul ne réagit pas toujours au clavier virtuel.
    const compact = window.matchMedia('(max-width: 700px), (max-height: 480px)').matches;
    if (!compact || !window.visualViewport) {
      modal.style.removeProperty('--rgpd-visual-height');
      modal.style.removeProperty('--rgpd-visual-top');
      return;
    }
    modal.style.setProperty('--rgpd-visual-height', Math.round(window.visualViewport.height) + 'px');
    modal.style.setProperty('--rgpd-visual-top', Math.round(window.visualViewport.offsetTop) + 'px');
  }

  window.visualViewport?.addEventListener('resize', syncModalViewport);
  window.visualViewport?.addEventListener('scroll', syncModalViewport);
  window.addEventListener('resize', syncModalViewport);

  function resetPaymentActions() {
    paymentRedirecting = false;
    if (wizardActions) wizardActions.hidden = false;
    if (switchJourney) switchJourney.hidden = !checkoutAvailable;
    if (payDiagnostic) {
      payDiagnostic.disabled = false;
      payDiagnostic.removeAttribute('aria-busy');
    }
  }

  function setJourney(mode) {
    journeyMode = checkoutAvailable && mode === 'direct' ? 'direct' : 'guide';
    journeyModeField.value = journeyMode;
    resetPaymentActions();
    status.className = 'form-status';
    status.textContent = '';
    const direct = journeyMode === 'direct';
    wizardTitle.textContent = direct ? 'Réserver le diagnostic personnalisé à 150 €.' : 'Trouvons la formule qui correspond à votre besoin.';
    journeyHint.textContent = direct
      ? 'Sans questionnaire : renseignez vos coordonnées et votre facturation, puis payez en sécurité. Aucun abonnement.'
      : 'Conseil gratuit : quatre étapes de questions, puis une demande sans paiement.';
    switchJourney.textContent = direct
      ? 'Je préfère être conseillé gratuitement sur mon forfait →'
      : 'Je préfère réserver directement le diagnostic à 150 € →';
    wizardCounter.hidden = direct;
    if (wizardProgress) wizardProgress.hidden = direct;
    paidDetails.hidden = !direct;
    quoteOption.hidden = true;
    quoteRequested.disabled = true;
    billingFieldsHelp.textContent = 'Renseignez l’adresse, le code postal et la ville pour établir vos factures.';
    paidPrivacy.hidden = !direct;
    paidNote.hidden = !direct;
    freePrivacyNotice.hidden = direct;
    form.querySelector('[name="name"]').required = direct;
    form.querySelector('[name="privacy_ack"]').required = direct;
    finalStepHeading.textContent = direct ? 'Vos coordonnées pour réserver' : 'Recevez une proposition pour votre situation';
    finalStepHelp.textContent = direct
      ? 'Ce diagnostic coûte 150 € en paiement unique. Indiquez vos coordonnées et votre facturation avant d’accéder au paiement sécurisé.'
      : 'Votre questionnaire et sa recommandation seront joints automatiquement. Entrez simplement votre e-mail pour demander une proposition, sans acompte.';
    form.querySelectorAll('[data-payment-required]').forEach(field => {
      field.required = false;
      field.setAttribute('aria-required', direct ? 'true' : 'false');
    });
    showStep(direct ? steps.length - 1 : 0);
  }

  const focusableSelector = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])'
  ].join(',');

  const labels = {
    cms: 'CMS / site',
    tools: 'Outils / usages',
    register: 'Registre',
    retention: 'Durées de conservation',
    processors: 'Prestataires / destinataires',
    trackers: 'Traceurs connus',
    forms_info: 'Information sous formulaires'
  };

  function openModal(mode = 'guide') {
    lastFocused = document.activeElement;
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    startedAt.value = String(Date.now());
    syncModalViewport();
    setJourney(mode);
    setTimeout(() => modal.querySelector('.wizard-close')?.focus(), 30);
  }

  function closeModal() {
    if (quoteSubmitted) {
      form.reset();
      delete form.dataset.quoteNonce;
      quoteSubmitted = false;
    }
    modal.hidden = true;
    modal.style.removeProperty('--rgpd-visual-height');
    modal.style.removeProperty('--rgpd-visual-top');
    document.body.style.overflow = '';
    if (lastFocused) lastFocused.focus();
  }

  openButtons.forEach(btn => btn.addEventListener('click', () => openModal(btn.dataset.journey || 'guide')));
  switchJourney?.addEventListener('click', () => setJourney(journeyMode === 'direct' ? 'guide' : 'direct'));
  closeButtons.forEach(btn => btn.addEventListener('click', closeModal));

  // Permet au bouton du comparateur de revenir sur la racine et d’ouvrir directement le diagnostic.
  if (window.location.hash === '#diagnostic') {
    openModal('guide');
  } else if (window.location.hash === '#diagnostic-direct') {
    openModal('direct');
  }

  window.addEventListener('pageshow', () => {
    if (paymentRedirecting) {
      resetPaymentActions();
      status.className = 'form-status';
      status.textContent = '';
    }
  });

  document.addEventListener('keydown', e => {
    if (modal.hidden) return;
    if (e.key === 'Escape') {
      closeModal();
      return;
    }
    if (e.key !== 'Tab') return;

    const dialog = modal.querySelector('[role="dialog"]');
    if (!dialog) return;
    const focusable = [...dialog.querySelectorAll(focusableSelector)].filter(element =>
      !element.hidden && element.getAttribute('aria-hidden') !== 'true' && element.getClientRects().length > 0
    );
    if (!focusable.length) return;

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    } else if (!dialog.contains(document.activeElement)) {
      e.preventDefault();
      first.focus();
    }
  });

  function showStep(index) {
    current = Math.max(0, Math.min(index, steps.length - 1));
    steps.forEach((step, i) => step.classList.toggle('is-active', i === current));
    stepNumber.textContent = String(current + 1);
    progressBar.style.width = `${((current + 1) / steps.length) * 100}%`;
    const direct = journeyMode === 'direct';
    const finalStep = current === steps.length - 1;
    prev.hidden = direct || current === 0;
    next.hidden = direct || finalStep;
    submit.hidden = direct || !finalStep;
    if (payDiagnostic) payDiagnostic.hidden = !checkoutAvailable || !direct || !finalStep;
    if (wizardActions) wizardActions.classList.toggle('is-final', finalStep);

    // Chaque étape repart du début de la fenêtre scrollable, sans remonter la page du fond.
    if (wizard) wizard.scrollTop = 0;

    if (current === steps.length - 1) {
      buildResult();
    }

    const heading = steps[current].querySelector('h3');
    if (heading) {
      heading.setAttribute('tabindex', '-1');
      heading.focus({preventScroll:true});
    }
  }

  function checkedValue(name) {
    return form.querySelector(`[name="${name}"]:checked`)?.value || '';
  }

  function checkedValues(name) {
    return [...form.querySelectorAll(`[name="${name}[]"]:checked`)].map(i => i.value);
  }

  function validateCurrentStep() {
    const required = [...steps[current].querySelectorAll('[required]')];
    const groupNames = [...new Set(required.map(el => el.name))];

    for (const name of groupNames) {
      const els = [...steps[current].querySelectorAll(`[name="${CSS.escape(name)}"]`)];
      const ok = els.some(el => {
        if (el.type === 'radio' || el.type === 'checkbox') return el.checked;
        return el.value.trim() !== '';
      });
      if (!ok) {
        els[0]?.focus();
        els[0]?.reportValidity();
        return false;
      }
    }
    return true;
  }

  function calculateRecommendation() {
    const cms = checkedValue('cms');
    const tools = checkedValues('tools');
    let score = 0;

    score += Math.min(tools.length, 5);
    if (tools.includes('Données sensibles')) score += 3;
    if (tools.includes('Salariés ou prestataires')) score += 1;
    if (tools.includes('Newsletter')) score += 1;
    if (tools.includes('E-commerce')) score += 1;
    if (tools.includes('Réservation en ligne')) score += 1;

    ['register','retention','processors','trackers','forms_info'].forEach(name => {
      const value = checkedValue(name);
      if (value === 'Non') score += 2;
      if (value === 'Je ne sais pas') score += 1;
    });

    if (cms === 'Je ne sais pas' || cms === 'Pas de site') {
      return {
        title: 'Commencer par le diagnostic personnalisé',
        price: '150 €',
        code: 'Diagnostic personnalisé 150 €',
        text: 'Votre situation mérite surtout d’être clarifiée avant de choisir un forfait. Le diagnostic personnalisé permet de vérifier ce qui est réellement applicable.'
      };
    }

    if (cms === 'Autre CMS') {
      return { title: 'Un accompagnement sur mesure', price: 'Sur devis', code: 'Sur devis personnalisé', text: 'Votre site ou CMS nécessite une étude spécifique. Transmettez votre demande : nous définirons le périmètre et le tarif avec vous.' };
    }

    if (score >= 9) {
      return {
        title: 'Le Pack Complet semble le plus probable',
        price: '990 €',
        code: 'Pack Complet 990 €',
        text: cms === 'WordPress'
          ? 'Plusieurs flux ou points d’organisation semblent se cumuler. Le Pack Complet permet de traiter la partie documentaire, les prestataires et l’audit technique. Sur WordPress, Dendrila Privacy peut être installé dans le site et utilisé lors des revues planifiées ; il ne fournit pas encore de surveillance distante automatique.'
          : 'Plusieurs flux ou points d’organisation semblent se cumuler. Le Pack Complet permet une revue plus approfondie. Dendrila Privacy n’est pas inclus car il est réservé à WordPress.'
      };
    }

    return {
      title: 'Le Pack Essentiel semble être le bon point de départ',
      price: '690 €',
      code: 'Pack Essentiel 690 €',
      text: cms === 'WordPress'
        ? 'Votre situation paraît compatible avec une remise au propre ciblée. Sur WordPress, Dendrila Privacy peut être installé et configuré dans le site pour être consulté lors des revues planifiées ; il ne remonte pas encore les informations à distance.'
        : 'Votre situation paraît compatible avec une remise au propre ciblée. La partie technique sera traitée sans Dendrila Privacy si le site n’est pas sous WordPress.'
    };
  }

  function buildSummary() {
    const parts = [];
    parts.push(`${labels.cms}: ${checkedValue('cms') || 'non renseigné'}`);
    const tools = checkedValues('tools');
    parts.push(`${labels.tools}: ${tools.length ? tools.join(', ') : 'aucun sélectionné'}`);
    ['register','retention','processors','trackers','forms_info'].forEach(name => {
      parts.push(`${labels[name]}: ${checkedValue(name) || 'non renseigné'}`);
    });
    return parts.join('\n');
  }

  function syncQuoteFields(r) {
    const pack = journeyMode === 'guide' && ['Pack Essentiel 690 €','Pack Complet 990 €'].includes(r.code);
    quoteOption.hidden = !pack;
    quoteRequested.disabled = !pack;
    const quote = pack && quoteRequested.checked;
    quoteFollowupOption.hidden = !quote;
    quoteFollowupOption.querySelector('input').disabled = !quote;
    if (pack) {
      const complete = r.code === 'Pack Complet 990 €';
      quoteSplit.textContent = complete ? 'Le Potager du Web : 650 € · Prestadmin : 340 € · Total : 990 €. Acompte à la signature (20 %) : 130 € + 68 €, soit 198 €.' : 'Le Potager du Web : 450 € · Prestadmin : 240 € · Total : 690 €. Acompte à la signature (20 %) : 90 € + 48 €, soit 138 €.';
      quoteFollowupLabel.textContent = complete ? 'Je souhaite aussi une proposition de suivi Renforcé (540 €/an au total, en supplément).' : 'Je souhaite aussi une proposition de suivi Essentiel (310 €/an au total, en supplément).';
    }
    paidDetails.hidden = !quote;
    form.querySelector('[name="name"]').required = quote;
    form.querySelectorAll('[data-payment-required]').forEach(field => {
      field.required = quote;
      field.setAttribute('aria-required', quote ? 'true' : 'false');
    });
    finalStepHeading.textContent = quote ? 'Vos coordonnées pour les deux devis' : 'Recevez une proposition pour votre situation';
    finalStepHelp.textContent = quote ? 'Renseignez vos coordonnées une seule fois. Les deux devis à tarif fixe vous seront envoyés automatiquement par e-mail, sauf si une vérification est nécessaire. La demande est gratuite ; un acompte de 20 % sera dû lors de la signature de chaque devis.' : 'Vos réponses et votre e-mail seront transmis sans acompte ni engagement.';
    billingFieldsHelp.textContent = 'Adresse en France pour établir vos devis. Pour une adresse à l’étranger, décochez la demande de devis et envoyez une demande simple.';
    submit.textContent = quote ? 'Demander mes deux devis · gratuit' : (pack ? 'Demander une proposition sans devis · gratuit' : (r.code === 'Sur devis personnalisé' ? 'Demander un devis personnalisé · gratuit' : 'Être recontacté pour ce diagnostic · gratuit'));
    return quote;
  }

  quoteRequested.addEventListener('change', () => {
    if(journeyMode === 'guide' && current === steps.length - 1) syncQuoteFields(calculateRecommendation());
  });

  function buildResult() {
    if (journeyMode === 'direct') {
      resultCard.innerHTML = `
        <p class="eyebrow">Réservation directe · sans questionnaire</p>
        <h3>Diagnostic personnalisé RGPD</h3>
        <p class="result-price">150 € · paiement unique</p>
        <p>Vous réservez un état des lieux avec Prestadmin et Le Potager du Web, sans devoir choisir un forfait maintenant.</p>
        <small>Le paiement ouvre une réservation, pas une certification de conformité.</small>
      `;
      recommendationField.value = 'Diagnostic personnalisé 150 €';
      summaryField.value = 'Réservation directe du diagnostic personnalisé RGPD à 150 € ; questionnaire non rempli.';
      return;
    }
    const r = calculateRecommendation();
    syncQuoteFields(r);
    resultCard.innerHTML = `
      <p class="eyebrow">Orientation indicative</p>
      <h3>${escapeHtml(r.title)}</h3>
      <p class="result-price">${escapeHtml(r.price)}</p>
      <p>${escapeHtml(r.text)}</p>
      <small>Cette orientation n'est pas une conclusion de conformité. Vous pouvez transmettre les réponses ci-dessus pour recevoir une proposition, sans payer d’acompte.</small>
    `;
    recommendationField.value = r.code;
    summaryField.value = buildSummary();
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, c => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'
    }[c]));
  }

  next.addEventListener('click', () => {
    if (journeyMode !== 'guide' || current === steps.length - 1) return;
    if (!validateCurrentStep()) return;
    showStep(current + 1);
  });

  prev.addEventListener('click', () => {
    if (journeyMode === 'guide' && current > 0) showStep(current - 1);
  });

  function paymentError(message, field = null) {
    status.className = 'form-status error';
    status.textContent = message;
    if (field) {
      field.focus();
      field.reportValidity?.();
    }
    return false;
  }

  function validateFinalContact() {
    status.className = 'form-status';
    status.textContent = '';
    if (!validateCurrentStep()) {
      return paymentError('Pour continuer vers le paiement, renseignez votre nom, votre e-mail et acceptez la politique de confidentialité.');
    }
    const email = form.querySelector('[name="email"]');
    const privacy = form.querySelector('[name="privacy_ack"]');
    if (email && !email.checkValidity()) {
      return paymentError('Vérifiez votre adresse e-mail avant de payer.', email);
    }
    if (privacy && !privacy.checked) {
      return paymentError('Acceptez la politique de confidentialité avant de payer.', privacy);
    }
    for (const field of form.querySelectorAll('[data-payment-required]')) {
      if (!String(field.value || '').trim()) {
        field.setCustomValidity('Ce champ est nécessaire pour établir les factures.');
        field.addEventListener('input', () => field.setCustomValidity(''), {once:true});
        return paymentError('Complétez votre adresse de facturation (adresse, code postal et ville) avant de payer.', field);
      }
    }
    const siren = form.querySelector('[name="billing_siren"]');
    if (siren && siren.value.trim()) {
      const normalized = siren.value.replace(/\s+/g, '');
      if (!/^\d{9}$/.test(normalized)) {
        siren.setCustomValidity('Le SIREN doit contenir 9 chiffres.');
        siren.addEventListener('input', () => siren.setCustomValidity(''), {once:true});
        return paymentError('Le SIREN doit contenir neuf chiffres, ou rester vide pour un particulier.', siren);
      }
      siren.value = normalized;
    }
    if (!startedAt.value) {
      return paymentError('Le questionnaire a perdu son état. Fermez-le puis rouvrez-le avant de payer.');
    }
    return true;
  }

  if (payDiagnostic) {
    payDiagnostic.addEventListener('click', () => {
      if (!checkoutAvailable || paymentRedirecting || current !== steps.length - 1) return;
      if (!validateFinalContact()) return;
      try {
        buildResult();
        status.className = 'form-status';
        status.textContent = 'Redirection vers le paiement sécurisé…';
        paymentRedirecting = true;
        payDiagnostic.disabled = true;
        payDiagnostic.setAttribute('aria-busy', 'true');
        if (wizardActions) wizardActions.hidden = true;
        if (switchJourney) switchJourney.hidden = true;

        const paymentForm = document.createElement('form');
        paymentForm.method = 'post';
        paymentForm.action = 'paiement.php';
        paymentForm.hidden = true;

        const data = new FormData(form);
        ['quote_requested','quote_followup','quote_nonce'].forEach(name => data.delete(name));
        if(!form.dataset.checkoutNonce){
          form.dataset.checkoutNonce=Array.from(crypto.getRandomValues(new Uint8Array(24)),b=>b.toString(16).padStart(2,'0')).join('');
        }
        data.set('checkout_nonce',form.dataset.checkoutNonce);
        data.set('service', 'diagnostic-personnalise');
        data.set('journey_mode', journeyMode);
        if (journeyMode === 'direct') {
          ['cms', 'tools[]', 'register', 'retention', 'processors', 'trackers', 'forms_info'].forEach(name => data.delete(name));
        }
        for (const [name, value] of data.entries()) {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = name;
          input.value = String(value);
          paymentForm.appendChild(input);
        }
        document.body.appendChild(paymentForm);
        // Call the native method explicitly in case a form control shadows "submit".
        HTMLFormElement.prototype.submit.call(paymentForm);
      } catch (error) {
        console.error('Impossible de préparer la redirection de paiement.', error);
        status.className = 'form-status error';
        status.textContent = 'Impossible d’ouvrir le paiement. Aucun règlement n’a été effectué. Réessayez ou envoyez votre demande gratuitement.';
        resetPaymentActions();
        if (switchJourney) switchJourney.hidden = !checkoutAvailable;
      }
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (quoteSubmitted || submit.disabled) return;
    if (journeyMode !== 'guide' || current !== steps.length - 1) return;
    if (!validateCurrentStep()) return;
    const email = form.querySelector('[name="email"]');
    if (!email || !email.checkValidity()) {
      status.className = 'form-status error';
      status.textContent = 'Indiquez une adresse e-mail valide pour recevoir une proposition.';
      email?.reportValidity();
      return;
    }
    buildResult();
    status.className = 'form-status';
    status.textContent = 'Transmission de vos réponses et de la recommandation…';
    submit.disabled = true;

    try {
      const payload = new FormData(form);
      const wantsQuote = !quoteOption.hidden && quoteRequested.checked;
      ['privacy_ack','payment_provider','checkout_nonce'].forEach(name => payload.delete(name));
      if(wantsQuote){
        if(!form.dataset.quoteNonce)form.dataset.quoteNonce=Array.from(crypto.getRandomValues(new Uint8Array(24)),b=>b.toString(16).padStart(2,'0')).join('');
        payload.set('quote_nonce',form.dataset.quoteNonce);
        payload.set('quote_requested','1');
      }else{
        // La demande simple reste limitée à l'e-mail et au questionnaire.
        ['name','company','phone','billing_address','billing_postcode','billing_city','billing_siren','message','quote_requested','quote_followup','quote_nonce'].forEach(name=>payload.delete(name));
      }
      const response = await fetch(form.action, {
        method: 'POST',
        body: payload,
        headers: {'X-Requested-With': 'XMLHttpRequest'}
      });

      const data = await response.json();
      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'Envoi impossible.');
      }

      status.className = 'form-status success';
      status.textContent = data.test ? (data.quote ? 'Mode test : les deux PDF fictifs sont en préparation. Ils seront envoyés uniquement à l’adresse administrateur. Aucun devis réel.' : 'Mode test : cette demande resterait en traitement manuel. Aucun e-mail commercial ni devis créé.') : data.quote ? 'Merci ! Votre demande de deux devis est enregistrée. Vous recevrez les deux PDF par e-mail, généralement sous 10 minutes, sauf si une vérification est nécessaire. Aucun paiement effectué.' : 'Merci ! Votre adresse et les réponses du questionnaire ont été transmises pour préparer une proposition. Aucun paiement effectué.';
      submit.hidden = true;
      if (payDiagnostic) payDiagnostic.hidden = true;
      prev.hidden = true;
      switchJourney.hidden = true;

      if(data.quote){
        quoteSubmitted=true;
        quoteOption.hidden=true;
      }else{
        setTimeout(() => {
          form.reset();
          closeModal();
        }, 2200);
      }
    } catch (err) {
      status.className = 'form-status error';
      status.textContent = err.message || 'Une erreur est survenue. Vous pouvez aussi écrire directement à contact@lepotager.org.';
    } finally {
      submit.disabled = false;
    }
  });
})();
