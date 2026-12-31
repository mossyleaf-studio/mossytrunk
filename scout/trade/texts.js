const LOCALES = { fr: 'fr-FR', en: 'en-IE', nl: 'nl-BE', de: 'de-DE' };

export const moneyIn = (language) => {
    const format = new Intl.NumberFormat(LOCALES[language], { style: 'currency', currency: 'EUR' });

    return (cents) => format.format(cents / 100);
};

export const PAGE_LANGUAGES = { fr: 'Français', en: 'English', nl: 'Nederlands', de: 'Deutsch' };

export const TEXTS = {
    fr: {
        title: 'Catalogue professionnel', madeFor: (shop) => `Préparé pour ${shop}`,
        intro: 'De petites créatures dessinées à la main, entre feuilles et mousse. Toutes les illustrations sont des créations originales du studio.',
        draft: 'Prix provisoires, à confirmer par Mossyleaf Studio.',
        starter: 'Remplir avec une première commande', empty: 'Vider',
        chosen: (shop) => (shop ? `Notre sélection pour ${shop}` : 'Notre sélection'), rest: 'Le reste de la gamme', all: 'Toute la gamme',
        kinds: { sticker: 'Sticker', stickersheet: 'Planche de stickers', print: 'Tirage', keychain: 'Porte-clés', phonestrap: 'Bijou de téléphone' },
        yours: 'prix boutique', resale: (price) => `Prix de vente ${price}`, soldOut: 'Épuisé pour le moment',
        quantity: (name) => `Quantité, ${name}`, less: 'Un de moins', more: 'Un de plus',
        pieces: (count) => `${count} pièce${count > 1 ? 's' : ''}`, missing: (price, minimum) => `Encore ${price} pour atteindre le minimum de ${minimum}`, reached: 'Le minimum est atteint', least: (minimum) => `Minimum de commande : ${minimum}`,
        see: 'Voir la commande', order: 'Votre commande', nothing: 'Choisissez des quantités dans le catalogue : la commande s’écrit ici.',
        shop: 'Boutique', person: 'Votre nom', address: 'Adresse de livraison', note: 'Message', preview: 'Texte de la commande',
        copy: 'Copier la commande', copied: 'Commande copiée. Collez-la dans votre réponse à notre e-mail.', refused: 'Le navigateur a refusé la copie : sélectionnez le texte et copiez-le.',
        how: 'Rien n’est envoyé depuis cette page. Copiez la commande et collez-la dans votre réponse à notre e-mail : nous confirmons les prix, les frais de port et le délai avant tout paiement.',
        orderFor: 'Commande de', each: 'pièce', total: 'Total', language: 'Langue',
    },
    en: {
        title: 'Trade catalogue', madeFor: (shop) => `Prepared for ${shop}`,
        intro: 'Small creatures drawn by hand among leaves and moss. Every illustration is the studio’s own original work.',
        draft: 'Draft prices, to be confirmed by Mossyleaf Studio.',
        starter: 'Fill in a first order', empty: 'Empty',
        chosen: (shop) => (shop ? `Our choice for ${shop}` : 'Our choice'), rest: 'The rest of the range', all: 'The whole range',
        kinds: { sticker: 'Sticker', stickersheet: 'Sticker sheet', print: 'Print', keychain: 'Keychain', phonestrap: 'Phone charm' },
        yours: 'shop price', resale: (price) => `Sells for ${price}`, soldOut: 'Sold out for now',
        quantity: (name) => `Quantity, ${name}`, less: 'One less', more: 'One more',
        pieces: (count) => `${count} ${count === 1 ? 'piece' : 'pieces'}`, missing: (price, minimum) => `${price} more to reach the ${minimum} minimum`, reached: 'Minimum reached', least: (minimum) => `Minimum order: ${minimum}`,
        see: 'See the order', order: 'Your order', nothing: 'Choose quantities in the catalogue: the order is written here.',
        shop: 'Shop', person: 'Your name', address: 'Delivery address', note: 'Message', preview: 'Text of the order',
        copy: 'Copy the order', copied: 'Order copied. Paste it in your reply to our email.', refused: 'The browser refused to copy: select the text and copy it.',
        how: 'Nothing is sent from this page. Copy the order and paste it in your reply to our email: we confirm prices, postage and delivery time before any payment.',
        orderFor: 'Order from', each: 'each', total: 'Total', language: 'Language',
    },
    nl: {
        title: 'Catalogus voor winkels', madeFor: (shop) => `Voorbereid voor ${shop}`,
        intro: 'Kleine wezens, met de hand getekend tussen bladeren en mos. Alle illustraties zijn eigen werk van de studio.',
        draft: 'Voorlopige prijzen, nog te bevestigen door Mossyleaf Studio.',
        starter: 'Een eerste bestelling invullen', empty: 'Leegmaken',
        chosen: (shop) => (shop ? `Onze keuze voor ${shop}` : 'Onze keuze'), rest: 'De rest van het aanbod', all: 'Het hele aanbod',
        kinds: { sticker: 'Sticker', stickersheet: 'Stickervel', print: 'Print', keychain: 'Sleutelhanger', phonestrap: 'Telefoonhanger' },
        yours: 'winkelprijs', resale: (price) => `Verkoopprijs ${price}`, soldOut: 'Tijdelijk uitverkocht',
        quantity: (name) => `Aantal, ${name}`, less: 'Eén minder', more: 'Eén meer',
        pieces: (count) => `${count} ${count === 1 ? 'stuk' : 'stuks'}`, missing: (price, minimum) => `Nog ${price} tot het minimum van ${minimum}`, reached: 'Minimum bereikt', least: (minimum) => `Minimumbestelling: ${minimum}`,
        see: 'Bestelling bekijken', order: 'Uw bestelling', nothing: 'Kies aantallen in de catalogus: de bestelling verschijnt hier.',
        shop: 'Winkel', person: 'Uw naam', address: 'Leveradres', note: 'Bericht', preview: 'Tekst van de bestelling',
        copy: 'Bestelling kopiëren', copied: 'Bestelling gekopieerd. Plak ze in uw antwoord op onze e-mail.', refused: 'De browser weigerde te kopiëren: selecteer de tekst en kopieer hem.',
        how: 'Deze pagina verstuurt niets. Kopieer de bestelling en plak ze in uw antwoord op onze e-mail: wij bevestigen prijzen, verzendkosten en levertijd voor elke betaling.',
        orderFor: 'Bestelling van', each: 'per stuk', total: 'Totaal', language: 'Taal',
    },
    de: {
        title: 'Händlerkatalog', madeFor: (shop) => `Vorbereitet für ${shop}`,
        intro: 'Kleine Wesen, von Hand gezeichnet zwischen Blättern und Moos. Alle Illustrationen sind eigene Werke des Studios.',
        draft: 'Vorläufige Preise, noch von Mossyleaf Studio zu bestätigen.',
        starter: 'Erste Bestellung einfüllen', empty: 'Leeren',
        chosen: (shop) => (shop ? `Unsere Auswahl für ${shop}` : 'Unsere Auswahl'), rest: 'Das übrige Sortiment', all: 'Das ganze Sortiment',
        kinds: { sticker: 'Sticker', stickersheet: 'Stickerbogen', print: 'Druck', keychain: 'Schlüsselanhänger', phonestrap: 'Handyanhänger' },
        yours: 'Händlerpreis', resale: (price) => `Verkaufspreis ${price}`, soldOut: 'Zurzeit ausverkauft',
        quantity: (name) => `Menge, ${name}`, less: 'Eins weniger', more: 'Eins mehr',
        pieces: (count) => `${count} Stück`, missing: (price, minimum) => `Noch ${price} bis zum Mindestwert von ${minimum}`, reached: 'Mindestwert erreicht', least: (minimum) => `Mindestbestellwert: ${minimum}`,
        see: 'Bestellung ansehen', order: 'Ihre Bestellung', nothing: 'Wählen Sie Mengen im Katalog: Die Bestellung erscheint hier.',
        shop: 'Laden', person: 'Ihr Name', address: 'Lieferadresse', note: 'Nachricht', preview: 'Text der Bestellung',
        copy: 'Bestellung kopieren', copied: 'Bestellung kopiert. Fügen Sie sie in Ihre Antwort auf unsere E-Mail ein.', refused: 'Der Browser hat das Kopieren verweigert: Markieren Sie den Text und kopieren Sie ihn.',
        how: 'Diese Seite verschickt nichts. Kopieren Sie die Bestellung und fügen Sie sie in Ihre Antwort auf unsere E-Mail ein: Wir bestätigen Preise, Versandkosten und Lieferzeit vor jeder Zahlung.',
        orderFor: 'Bestellung von', each: 'pro Stück', total: 'Summe', language: 'Sprache',
    },
};
