export { orderLink, readOrderLink } from './link.js';

const FLEMISH = /antwerp|anvers|vla|flander|flandre|limburg|limbourg|leuven|louvain$|vlaams/i;
const FRENCH_SWISS = /gen[eè]v|vaud|valais|neuch|jura|fribourg|lausanne/i;
const BY_COUNTRY = { FR: 'fr', LU: 'fr', NL: 'nl', DE: 'de', ES: 'es', IT: 'it', GB: 'en' };
export const LANGUAGES = { fr: 'French', en: 'English', nl: 'Dutch', de: 'German', es: 'Spanish', it: 'Italian' };

export function languageOf({ country, area }) {
    if (country === 'BE') {
        return FLEMISH.test(area ?? '') ? 'nl' : 'fr';
    }
    if (country === 'CH') {
        return FRENCH_SWISS.test(area ?? '') ? 'fr' : 'de';
    }

    return BY_COUNTRY[country] ?? 'en';
}

const GAPS = { person: '[your name]', siret: '[SIRET]', insurance: '[insurer and policy number]', email: '[email]', phone: '[phone]' };

const WARES = {
    fr: { sticker: 'stickers', stickersheet: 'planches de stickers', print: 'tirages', keychain: 'porte-clés', phonestrap: 'bijoux de téléphone' },
    en: { sticker: 'stickers', stickersheet: 'sticker sheets', print: 'prints', keychain: 'keychains', phonestrap: 'phone charms' },
    nl: { sticker: 'stickers', stickersheet: 'stickervellen', print: 'prints', keychain: 'sleutelhangers', phonestrap: 'telefoonhangers' },
    de: { sticker: 'Sticker', stickersheet: 'Stickerbögen', print: 'Drucke', keychain: 'Schlüsselanhänger', phonestrap: 'Handyanhänger' },
    es: { sticker: 'pegatinas', stickersheet: 'láminas de pegatinas', print: 'láminas ilustradas', keychain: 'llaveros', phonestrap: 'colgantes de móvil' },
    it: { sticker: 'adesivi', stickersheet: 'fogli di adesivi', print: 'stampe', keychain: 'portachiavi', phonestrap: 'ciondoli per telefono' },
};

const TEXTS = {
    fr: {
        subject: (event, when) => `Candidature exposant : ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Bonjour,',
        who: 'Mossyleaf Studio dessine de petits êtres parmi les feuilles et la mousse, à la main, et les décline en stickers, planches de stickers, tirages et porte-clés.',
        wish: (event, city, when) => `Nous aimerions tenir un stand à ${event}, à ${city}${when ? `, ${when}` : ''}.`,
        town: '[ville]',
        range: 'Sur le stand, deux collections originales du studio, de 3 € à 12 € la pièce :\n– Mossy Fauna : renard, cerf, tanuki et shiba ;\n– Chats noirs : champignons, citrouilles, boulangerie et souche.',
        need: (size) => `Il nous faudrait un petit emplacement (${size}).`,
        size: 'environ 2 m, une table',
        askDate: 'Pourriez-vous nous indiquer les dates de la prochaine édition et l’ouverture des candidatures ?',
        ask: (parts) => `Pourriez-vous nous indiquer ${parts.join(' et ')} ?`,
        price: 'le tarif d’un emplacement créateur', deadline: 'la date limite de candidature',
        papers: (siret, insurance) => `SIRET : ${siret}. Responsabilité civile professionnelle : ${insurance}.`,
        more: 'Le travail du studio : https://mossyleaf.studio/fr/ et @mossyleaf.studio sur Instagram.',
        thanks: 'Merci beaucoup pour votre réponse,',
        and: ' et ',
        shopSubject: (shop) => `Stickers et tirages illustrés pour ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `Pour votre boutique, nous pensons surtout à nos ${wares} : deux collections originales, Mossy Fauna (renard, cerf, tanuki, shiba) et Chats noirs.`,
        shopLink: 'Le catalogue professionnel et le bon de commande préparés pour vous :',
        deposit: 'Si vous travaillez plutôt en dépôt-vente, dites-le-nous : nous pouvons en parler.',
        shopEnd: 'Nous pouvons aussi vous envoyer quelques exemplaires à regarder.',
    },
    en: {
        subject: (event, when) => `Stand application: ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Hello,',
        who: 'Mossyleaf Studio draws small creatures among leaves and moss, by hand, and turns them into stickers, sticker sheets, prints and keychains.',
        wish: (event, city, when) => `We would love to have a stand at ${event} in ${city}${when ? `, ${when}` : ''}.`,
        town: '[town]',
        range: 'On the stand, two original collections by the studio, from €3 to €12 a piece:\n– Mossy Fauna: fox, deer, tanuki and shiba;\n– Black Cats: mushrooms, pumpkins, bakery and tree stump.',
        need: (size) => `We would need a small space (${size}).`,
        size: 'about 2 m, one table',
        askDate: 'Could you tell us the dates of the next edition and when applications open?',
        ask: (parts) => `Could you tell us ${parts.join(' and ')}?`,
        price: 'the price of a maker’s stand', deadline: 'the closing date for applications',
        papers: (siret, insurance) => `French business number (SIRET): ${siret}. Public liability insurance: ${insurance}.`,
        more: 'Our work: https://mossyleaf.studio/ and @mossyleaf.studio on Instagram.',
        thanks: 'Thank you very much,',
        and: ' and ',
        shopSubject: (shop) => `Illustrated stickers and prints for ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `For your shop we think first of our ${wares}: two original collections, Mossy Fauna (fox, deer, tanuki, shiba) and Black Cats.`,
        shopLink: 'The trade catalogue and order form we prepared for you:',
        deposit: 'If you prefer to work on consignment, tell us and we can talk about it.',
        shopEnd: 'We can also send you a few pieces to look at.',
    },
    nl: {
        subject: (event, when) => `Aanmelding standhouder: ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Hallo,',
        who: 'Mossyleaf Studio tekent met de hand kleine wezens tussen bladeren en mos en maakt er stickers, stickervellen, prints en sleutelhangers van.',
        wish: (event, city, when) => `Wij staan graag met een stand op ${event} in ${city}${when ? `, ${when}` : ''}.`,
        town: '[plaats]',
        range: 'Op de stand: twee originele collecties van de studio, van € 3 tot € 12 per stuk:\n– Mossy Fauna: vos, hert, tanuki en shiba;\n– Zwarte katten: paddenstoelen, pompoenen, bakkerij en boomstronk.',
        need: (size) => `Wij hebben een kleine plek nodig (${size}).`,
        size: 'ongeveer 2 m, één tafel',
        askDate: 'Kunt u ons de data van de volgende editie laten weten, en wanneer de inschrijving opent?',
        ask: (parts) => `Kunt u ons ${parts.join(' en ')} laten weten?`,
        price: 'de prijs van een stand voor makers', deadline: 'de uiterste inschrijfdatum',
        papers: (siret, insurance) => `Frans ondernemingsnummer (SIRET): ${siret}. Aansprakelijkheidsverzekering: ${insurance}.`,
        more: 'Ons werk: https://mossyleaf.studio/ en @mossyleaf.studio op Instagram.',
        thanks: 'Hartelijk dank voor uw antwoord,',
        and: ' en ',
        shopSubject: (shop) => `Geïllustreerde stickers en prints voor ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `Voor uw winkel denken wij vooral aan onze ${wares}: twee originele collecties, Mossy Fauna (vos, hert, tanuki, shiba) en Zwarte katten.`,
        shopLink: 'De catalogus voor winkels en het bestelformulier die wij voor u hebben klaargezet:',
        deposit: 'Werkt u liever in consignatie? Laat het ons weten, dan bespreken we het.',
        shopEnd: 'Wij kunnen u ook een paar exemplaren sturen om te bekijken.',
    },
    de: {
        subject: (event, when) => `Bewerbung um einen Stand: ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Guten Tag,',
        who: 'Mossyleaf Studio zeichnet von Hand kleine Wesen zwischen Blättern und Moos und macht daraus Sticker, Stickerbögen, Drucke und Schlüsselanhänger.',
        wish: (event, city, when) => `Wir hätten gern einen Stand auf der Veranstaltung ${event} in ${city}${when ? `, ${when}` : ''}.`,
        town: '[Ort]',
        range: 'Am Stand zeigen wir zwei eigene Kollektionen des Studios, von 3 € bis 12 € pro Stück:\n– Mossy Fauna: Fuchs, Hirsch, Tanuki und Shiba;\n– Schwarze Katzen: Pilze, Kürbisse, Bäckerei und Baumstumpf.',
        need: (size) => `Wir bräuchten einen kleinen Platz (${size}).`,
        size: 'etwa 2 m, ein Tisch',
        askDate: 'Könnten Sie uns die Termine der nächsten Ausgabe nennen und wann die Bewerbung beginnt?',
        ask: (parts) => `Könnten Sie uns ${parts.join(' und ')} nennen?`,
        price: 'den Preis für einen Künstlerstand', deadline: 'den Bewerbungsschluss',
        papers: (siret, insurance) => `Französische Unternehmensnummer (SIRET): ${siret}. Betriebshaftpflicht: ${insurance}.`,
        more: 'Unsere Arbeit: https://mossyleaf.studio/ und @mossyleaf.studio auf Instagram.',
        thanks: 'Vielen Dank für Ihre Antwort,',
        and: ' und ',
        shopSubject: (shop) => `Illustrierte Sticker und Drucke für ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `Für Ihren Laden denken wir vor allem an diese Artikel: ${wares}. Es sind zwei eigene Kollektionen, Mossy Fauna (Fuchs, Hirsch, Tanuki, Shiba) und Schwarze Katzen.`,
        shopLink: 'Der Händlerkatalog und das Bestellformular, die wir für Sie vorbereitet haben:',
        deposit: 'Wenn Sie lieber auf Kommission arbeiten, sagen Sie es uns, dann sprechen wir darüber.',
        shopEnd: 'Wir schicken Ihnen auch gern einige Stücke zur Ansicht.',
    },
    es: {
        subject: (event, when) => `Solicitud de puesto: ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Hola:',
        who: 'Mossyleaf Studio dibuja a mano pequeños seres entre hojas y musgo, y los convierte en pegatinas, láminas ilustradas y llaveros.',
        wish: (event, city, when) => `Nos gustaría tener un puesto en ${event}, en ${city}${when ? `, ${when}` : ''}.`,
        town: '[ciudad]',
        range: 'En el puesto, dos colecciones originales del estudio, de 3 € a 12 € la pieza:\n– Mossy Fauna: zorro, ciervo, tanuki y shiba;\n– Gatos negros: setas, calabazas, panadería y tocón.',
        need: (size) => `Necesitaríamos un espacio pequeño (${size}).`,
        size: 'unos 2 m, una mesa',
        askDate: '¿Podrían indicarnos las fechas de la próxima edición y cuándo se abren las solicitudes?',
        ask: (parts) => `¿Podrían indicarnos ${parts.join(' y ')}?`,
        price: 'el precio de un puesto para creadores', deadline: 'la fecha límite de solicitud',
        papers: (siret, insurance) => `Número de empresa francés (SIRET): ${siret}. Seguro de responsabilidad civil: ${insurance}.`,
        more: 'Nuestro trabajo: https://mossyleaf.studio/ y @mossyleaf.studio en Instagram.',
        thanks: 'Muchas gracias por su respuesta,',
        and: ' y ',
        shopSubject: (shop) => `Pegatinas y láminas ilustradas para ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `Para su tienda pensamos sobre todo en estos productos: ${wares}. Son dos colecciones originales, Mossy Fauna (zorro, ciervo, tanuki, shiba) y Gatos negros.`,
        shopLink: 'El catálogo para tiendas y la hoja de pedido que hemos preparado para ustedes:',
        deposit: 'Si prefieren trabajar en depósito, díganoslo y lo hablamos.',
        shopEnd: 'También podemos enviarles algunas piezas de muestra.',
    },
    it: {
        subject: (event, when) => `Richiesta di stand: ${event}${when ? `, ${when}` : ''} – Mossyleaf Studio`,
        hello: 'Buongiorno,',
        who: 'Mossyleaf Studio disegna a mano piccole creature tra foglie e muschio e le trasforma in adesivi, stampe e portachiavi.',
        wish: (event, city, when) => `Ci piacerebbe avere uno stand a ${event}, a ${city}${when ? `, ${when}` : ''}.`,
        town: '[città]',
        range: 'Allo stand, due collezioni originali dello studio, da 3 € a 12 € al pezzo:\n– Mossy Fauna: volpe, cervo, tanuki e shiba;\n– Gatti neri: funghi, zucche, panetteria e ceppo.',
        need: (size) => `Ci servirebbe un piccolo spazio (${size}).`,
        size: 'circa 2 m, un tavolo',
        askDate: 'Potreste indicarci le date della prossima edizione e quando aprono le candidature?',
        ask: (parts) => `Potreste indicarci ${parts.join(' e ')}?`,
        price: 'il prezzo di uno stand per creatori', deadline: 'il termine per le candidature',
        papers: (siret, insurance) => `Numero d’impresa francese (SIRET): ${siret}. Assicurazione di responsabilità civile: ${insurance}.`,
        more: 'Il nostro lavoro: https://mossyleaf.studio/ e @mossyleaf.studio su Instagram.',
        thanks: 'Grazie mille per la risposta,',
        and: ' e ',
        shopSubject: (shop) => `Adesivi e stampe illustrate per ${shop} – Mossyleaf Studio`,
        shopPick: (wares) => `Per il vostro negozio pensiamo soprattutto a questi articoli: ${wares}. Sono due collezioni originali, Mossy Fauna (volpe, cervo, tanuki, shiba) e Gatti neri.`,
        shopLink: 'Il catalogo per negozi e il modulo d’ordine preparati per voi:',
        deposit: 'Se preferite il conto vendita, ditecelo e ne parliamo.',
        shopEnd: 'Possiamo anche inviarvi qualche pezzo da vedere.',
    },
};

const DATE_LOCALE = { en: 'en-GB' };

export function dateRange(start, end, language) {
    const format = new Intl.DateTimeFormat(DATE_LOCALE[language] ?? language, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

    return (end && end !== start ? format.formatRange(new Date(start), new Date(end)) : format.format(new Date(start))).replace(/ – /g, '–').replace(/\s*–\s*/g, (dash) => (dash.trim() === dash ? dash : ' – '));
}

const signature = (facts) => [facts.person || GAPS.person, 'Mossyleaf Studio', facts.email || GAPS.email, facts.phone || GAPS.phone].join('\n');
const missingFrom = (facts, names) => names.filter((name) => !facts[name]);
const joined = (list, and) => (list.length > 1 ? list.slice(0, -1).join(', ') + and + list.at(-1) : list.join(''));

export function application(event, facts, language) {
    const text = TEXTS[language];
    const dated = event.date_status === 'announced' && event.start;
    const when = dated ? dateRange(event.start, event.end, language) : null;
    const unknown = [
        event.price_status === 'not_published' && text.price,
        dated && !event.application_closes && text.deadline,
    ].filter(Boolean);
    const body = [
        text.hello,
        event[`opening_${language}`],
        text.who,
        text.wish(event.name, event.city ?? text.town, when),
        text.range,
        [text.need(facts.stand || text.size), dated ? '' : text.askDate, unknown.length ? text.ask(unknown) : ''].filter(Boolean).join(' '),
        text.papers(facts.siret || GAPS.siret, facts.insurance || GAPS.insurance),
        text.more,
        `${text.thanks}\n${signature(facts)}`,
    ].filter(Boolean).join('\n\n');

    return { subject: text.subject(event.name, when), body, missing: missingFrom(facts, ['person', 'siret', 'insurance', 'email', 'phone']) };
}

export function shopMessage(shop, facts, language, link) {
    const text = TEXTS[language];
    const wares = (shop.pick?.length ? shop.pick : ['sticker', 'print']).map((ware) => WARES[language][ware]).filter(Boolean);
    const body = [
        text.hello,
        shop[`opening_${language}`],
        text.who,
        text.shopPick(joined(wares, text.and)),
        `${text.shopLink}\n${link}`,
        [text.shopEnd, shop.buys === 'deposit' || shop.buys === 'rents_shelf' ? text.deposit : ''].filter(Boolean).join(' '),
        text.more,
        `${text.thanks}\n${signature(facts)}`,
    ].filter(Boolean).join('\n\n');

    return { subject: text.shopSubject(shop.name), body, missing: missingFrom(facts, ['person', 'email', 'phone']) };
}
