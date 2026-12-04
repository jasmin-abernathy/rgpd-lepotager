# rgpd-lepotager

Code de **rgpd.lepotager.org** — mini-site et comparateur RGPD Le Potager / Prestadmin.

## Structure

- `index.php`, `contact.php`, `confidentialite.php`, `mentions-legales.php` : site principal ;
- `comparateur/` : comparateur RGPD ;
- `cron/` : collecte, découverte et reconstruction des données ;
- `cron/private/` : configuration et données de travail non publiques ;
- `assets/` : styles, scripts et identité visuelle ;
- `includes/site-header.php` : composant unique du header public ;
- `assets/site-header.css` : styles et variantes du header commun / Potager / Prestadmin.

## Header public : une seule source de vérité

Le header ne doit plus être recodé ou maquillé séparément selon les pages.

La structure commune est :

1. identité `RGPD au propre` + `organisation × numérique` ;
2. bandeau de marque selon le canal (`direct`, `potager`, `prestadmin`) ;
3. CTA unique `Diagnostic rapide` à droite, avec l'éclair `⌁` ;
4. navigation secondaire.

L'accueil et le comparateur utilisent tous les deux `includes/site-header.php`. Les différences de marque doivent rester limitées aux textes et aux variables/styles de `assets/site-header.css`.

Le diagnostic n'est pas dupliqué dans le hero : sur l'accueil le CTA du header ouvre directement le parcours ; depuis le comparateur il revient sur la racine avec `#diagnostic`, puis `assets/app.js` ouvre le parcours automatiquement.

## Important : fichiers volontairement absents de Git

Le dépôt **ne contient pas les secrets ni les données runtime de production** :

- `cron/private/discovery-admin.php` — identifiants de la revue des sources ;
- `cron/private/candidates.json` — candidats découverts par le crawl ;
- `cron/private/observations-private.json` — observations internes ;
- `comparateur/data/sources.json` — données publiques générées par les cron ;
- fichiers de logs / derniers runs.

Des fichiers `.example` sont fournis pour une nouvelle installation.

### Première installation neuve

```bash
cp cron/private/discovery-admin.example.php cron/private/discovery-admin.php
cp cron/private/candidates.example.json cron/private/candidates.json
cp cron/private/observations-private.example.json cron/private/observations-private.json
cp comparateur/data/sources.example.json comparateur/data/sources.json
```

Ensuite, remplacer le mot de passe d'exemple dans `cron/private/discovery-admin.php`.

## Synchronisation d'un site live existant

Sur un serveur qui possède déjà ces fichiers runtime, **ne les supprimez pas** lors du déploiement. Ils sont ignorés par Git afin que les cron puissent les modifier sans salir le dépôt et sans conflit au prochain pull.

GitHub doit rester la source de vérité pour le **code**. Les données générées et secrets restent sur le serveur.

## Sécurité

- Le dossier `cron/` est bloqué depuis le Web par `.htaccess`.
- `cron/private/` est également bloqué par `.htaccess`.
- `config.php` est bloqué par le `.htaccess` racine.
- Aucun mot de passe réel ne doit être commité.


## Parcours de réservation et visibilité de l'offre

L'accueil et la carte tarifaire mettent en avant la réservation du diagnostic personnalisé à **150 €**.
Le visiteur ouvre le même questionnaire depuis les différents boutons ; à l'étape finale il peut
soit envoyer une demande gratuite, soit réserver avec paiement PayPal lorsque ce moyen est disponible. Les champs
de facturation ne sont exigés que pour le paiement. Les autres offres demeurent sur devis.

Le paiement en production dépend de la configuration privée du serveur : **ne pas déclarer
la transaction validée de bout en bout avant un essai contrôlé sur l'hébergement**.
La page de confidentialité décrit désormais la conservation des commandes payées et non
payées ainsi que l'intervention de PayPal et de Stancer pour les opérations historiques.

## Paiement ponctuel du diagnostic personnalisé

Le diagnostic précédemment libellé « diagnostic humain » est désormais nommé **diagnostic personnalisé**.

Seule cette prestation ponctuelle à **150 €** est actuellement payable directement sur le site. Les suivis annuels restent hors de ce parcours et les packs à 690/990 € conservent leur logique de devis/factures séparées entre Prestadmin et Le Potager.

Le paiement :
- utilise la passerelle PayPal partagée du Potager pour les nouvelles réservations, selon la politique privée de disponibilité ; Stancer reste accessible au rapprochement historique ;
- fixe le montant de 150 € côté serveur et refuse les autres prestations dans ce tunnel ;
- vérifie une capture PayPal confirmée, le montant et la référence via le registre partagé et l'API PayPal ;
- protège la création et la finalisation par un identifiant de tentative et un verrou ;
- stocke le dossier hors webroot dans `/home/sc1leja3715/stancer-private/private/rgpd-payments` ;
- prépare les deux factures et notifie les partenaires seulement après confirmation du paiement.

Les packs à 690/990 € sont proposés après devis et facturés séparément ; les suivis annuels restent hors du tunnel de paiement ponctuel. Aucun nouveau tarif, montant ou prélèvement n'est déduit des réponses du questionnaire.


## Double facturation du diagnostic à 150 €

Le diagnostic personnalisé est ventilé **50 / 50** après confirmation du paiement :

- **Le Potager du Web — Juliane Lévêque, EI** : 75 € — SIRET **808 087 399 00032** ;
- **Prestadmin — Camille Poirel, EI** : 75 € — SIRET **944 326 917 00019**.

Les deux émetteurs sont configurés à l’adresse `3 rue Brunehaut, 57000 Metz`.

Chaque prestataire dispose d’une série chronologique indépendante dédiée à ce tunnel :
- `LPW-RGPD-AAAA-0001` ;
- `PREST-RGPD-AAAA-0001`.

Les PDF sont générés uniquement après confirmation du règlement par le prestataire et stockés hors webroot dans
`/home/sc1leja3715/stancer-private/private/rgpd-invoices`.
Le retour de paiement fournit deux liens protégés vers `facture.php`.

### Régime TVA

Les deux entreprises sont actuellement en **franchise en base de TVA**.

Les deux factures de 75 € sont donc émises **sans TVA**, avec la mention :

> TVA non applicable, art. 293 B du CGI.

Le générateur fixe ce régime directement pour Le Potager du Web et Prestadmin. Il n’attend plus de paramètre TVA dans la configuration privée.


## Deux devis automatiques pour les packs RGPD

Les demandes explicites de devis en fin de parcours sont mises en file privée dans `~/private/rgpd-quotes` (0700/0600), puis traitées par deux workers CLI distincts. L'orientation est recalculée côté serveur. Les montants des brouillons natifs Dolibarr sont fixés par prestataire : Essentiel 450 € Potager et 240 € Prestadmin ; Complet 650 € Potager et 340 € Prestadmin. La même référence RGPDQ relie les deux propositions. Les deux brouillons sont préparés avant validation native et génération des PDF. Les deux PDF sont transmis dans un seul e-mail transactionnel, sans acceptation, facture ni paiement. Les CMS sur mesure, les demandes simples et le suivi annuel restent en traitement manuel. Un conflit d'identité ou une remise au serveur mail incertaine exige une revue humaine ; aucune relance automatique ambiguë. La demande simple reste accessible sans devis avec uniquement l'e-mail et le questionnaire. L'intérêt pour le suivi annuel est transmis sans chiffrage par prestataire tant que sa ventilation n'est pas convenue.

`php tools/quote-worker.php potager check` et `php tools/quote-worker.php prestadmin check` vérifient les installations et la file. Le mode run traite les demandes réelles, pas les fixtures. Les devis sont idempotents par référence externe ; une identité existante incompatible est mise en revue sans fusion ni écrasement. Les deux bases, l'identité de chaque émetteur, la devise et la TVA sont contrôlées avant toute création.

## Mode test administrateur des devis

Accès privé par code e-mail sur /test-devis.php (destinataire autorisé : jasmin@lepotager.org). La session expire après une heure ; les codes expirent après 15 minutes. Le questionnaire réel est réutilisé avec une action de formulaire exclusivement dédiée au test et le paiement désactivé. Les réponses sur mesure ne provoquent aucun envoi. Les deux modèles PDF natifs cyan de Dolibarr sont exécutés en lecture seule, sans création de tiers ni validation commerciale, avec une identité fictive, un marquage spécimen et un répertoire privé dédié. L'e-mail utilise le même assemblage MIME que la production, mais le destinataire est imposé et le sujet marqué TEST. Ne jamais utiliser un dossier de production pour ce mode. Les workers CLI séparés sont appelés toutes les cinq minutes. Le test ne valide pas les écritures réelles en base ni la numérotation commerciale.

## Acompte sur les devis RGPD

La demande de devis reste gratuite. A la signature de chaque devis de prestation, acompte de 20 % TTC au bénéfice de son propre émetteur ; le solde de 80 % est indiqué sans échéance supplémentaire inventée. Les devis Essentiel prévoient 90 € (Potager) + 48 € (Prestadmin), les devis Complet 130 € + 68 €. Même texte sur les PDF réels et de test, et montants dans le mail. Le diagnostic prépayé à 150 € reste inchangé. Pas de paiement ou facture d'acompte automatique ; les offres sur mesure restent préparées manuellement. Les devis déjà émis ne sont pas modifiés.

### Modèles Dolibarr

Les devis RGPD et les spécimens administrateur utilisent le même modèle natif sélectionné dans chaque Dolibarr. Cyan est pris en charge pour les deux émetteurs ; `potagerdevis` (module `potagerfacture`) est aussi autorisé pour le Potager et `prestadmindevis` (module `prestadminfacture`) pour Prestadmin. Tout autre modèle exige une revue préalable. Le test utilise toujours un tiers fictif et une transaction en lecture seule. La sélection du modèle est propre à chaque instance.

### Présentation de l'e-mail transactionnel des devis

Le corps du message est généré par `includes/quote-email.php` (HTML responsive à styles inline et version texte accessible, même contenu commercial). Le MIME `multipart/mixed` contient un `multipart/alternative` suivi des deux PDF. Palette RGPD/Potager et Prestadmin, montants par émetteur, total TTC, acompte et solde, prochaine étape et référence. Aucun pixel de suivi, image distante ni bouton de paiement. La mention test n'apparaît qu'en mode test. Destinataires, pièces jointes, contrôles et idempotence inchangés.

Les réponses aux e-mails de devis sont adressées aux deux prestataires (`Reply-To: contact@lepotager.org, contact@prestadmin57.fr` en production), quel que soit le site d'origine. Le destinataire initial reste le prospect (ou l'administrateur en mode test), sans copie automatique.
