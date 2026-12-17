# Settings

The workspace's own configuration: connected selling services, order, supplier order and product reference formats, planning defaults, colours.

## Sub-features

- `account`: the workspace name "Espace de travail" and the button-link "Gérer mon compte mossyleaf" (only when the accounts URL is set; it is on this stack).
- `services`: card "Services connectés": "Ajouter un service" lists SumUp, Etsy, the website shop ("Autre service"), and "Déjà ajouté" on those in use; each connected service shows a status (Accès incomplets, Prêt, Connecté, À connecter).
- `service-form`: dialog "Ajouter {service}" / "Modifier {service}": fields per service (SumUp: Code marchand, Clé API; Etsy: Keystring, Shared secret, "Adresse de retour" with "Copier l'adresse de retour"; website: Adresse du site, Jeton), "Où rattacher les ventes" (Au marché du jour / En ligne), "Quand un article est inconnu" (Créer le produit / Me demander).
- `service-actions`: per service "Importer les ventes", "Importer le catalogue", "Publier le catalogue", "Écrire les références sur {service}", "Connecter la boutique" (Etsy sign-in), "Déconnecter", edit, "Retirer".
- `items-linker`: "Articles {service}": "Articles à associer" and "Articles déjà associés (N)" with "Associer" per row (dialog "Enregistrer l'association"), "Relancer l'import {service}".
- `connect-callback`: after the outside sign-in the browser returns to the settings with a banner ("… connecté", "La connexion à … a été annulée", "n'a pas pu confirmer la connexion").
- `references`: card "Références": formats of orders, supplier orders and products, each with an example and "Modifier le format des {kind}": Format, Balises (Date, Année, Mois, Jour, Heure et minute, Numéro croissant, Code aléatoire, Code du type, Début du nom), "Revenir au format d'origine", scope "Prochaines créations seulement" / "Renuméroter aussi l'existant".
- `planning-settings`: card "Planning": "Marge" (days), "Jour de repos", "Étapes de sortie" ("Ajouter une étape", rename, days, per design, waiting, move, remove), "Enregistrer".
- `appearance`: card "Apparence": themes Mousse, Terre cuite, Fjord, Prune, Nuit and custom "Fond" and "Accent" colours; saved with the account.

## How to get to it (user POV)

- Menu "Paramètres" (`/settings`); the order list's "Associer les articles" link goes to the items linker; "Connecter la boutique" leaves for the service's own sign-in and returns to `/settings/{service}/callback`.
- The service actions appear by service state and kind: catalogue actions only on website and Etsy-like services that support them.

## Driving it with verify

- `discard-guard`: in the "Ajouter SumUp" form, a typed key then Esc, a click outside or "Fermer" opens "Abandonner la saisie ?"; the service picker closes at once.
- Handles: heading "Paramètres", button "Ajouter un service", dialog names above, theme radios by name.
- Tour: the page, the add-service picker, the "Modifier Etsy" and "Modifier Site web" forms (nothing typed), the first "Articles" linker dialog, the order reference format dialog, the planning card, then the theme "Fjord" clicked (toast "Apparence enregistrée.") and "Mousse" restored. Themes are radios: `getByRole('radio', { name: 'Fjord' })`.
- Connect, callback and any import need a service the verify stack cannot reach: only the fakes of the project's own e2e suite are safe, never a real key.
- The rest-day dropdown ("lundi") traps the page's accessibility tree while open: close it before reaching other controls.

## Gotchas

- The fixture workspace has two connected services, "Etsy" and "Site web" (fake keys), with "1 article à associer" on one of them; there is no SumUp service, but the product list still offers "Exporter pour SumUp".
- Nothing in the tour presses "Importer les ventes" or "Publier le catalogue": they would call the service.
- Appearance changes persist: the tour restores the default theme.
- Not driven: any service connection, import or publish; saving a reference format; saving the planning card.
