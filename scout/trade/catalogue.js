const FOX = { fr: 'Renard', en: 'Fox', nl: 'Vos', de: 'Fuchs' };
const DEER = { fr: 'Cerf', en: 'Deer', nl: 'Hert', de: 'Hirsch' };
const TANUKI = { fr: 'Tanuki', en: 'Tanuki', nl: 'Tanuki', de: 'Tanuki' };
const SHIBA = { fr: 'Shiba', en: 'Shiba', nl: 'Shiba', de: 'Shiba' };
const BOBTAIL = { fr: 'Chat bobtail', en: 'Bobtail cat', nl: 'Bobtailkat', de: 'Bobtail-Katze' };
const MARTEN = { fr: 'Martre', en: 'Marten', nl: 'Marter', de: 'Marder' };
const MUSHROOMS = { fr: 'Chat aux champignons', en: 'Mushroom cat', nl: 'Paddenstoelenkat', de: 'Pilzkatze' };
const PUMPKINS = { fr: 'Chat aux citrouilles', en: 'Pumpkin cat', nl: 'Pompoenkat', de: 'Kürbiskatze' };
const WOODLAND = { fr: 'Chat sur une souche', en: 'Woodland cat', nl: 'Boskat', de: 'Waldkatze' };
const BUTTERFLY = { fr: 'Chat papillon', en: 'Butterfly cat', nl: 'Vlinderkat', de: 'Schmetterlingskatze' };
const FLOWERS = { fr: 'Chat au vase', en: 'Flower cat', nl: 'Bloemenkat', de: 'Blumenkatze' };

export const PRODUCTS = [
    { id: 'fox-sticker', kind: 'sticker', retail: 300, name: FOX, first: true },
    { id: 'deer-sticker', kind: 'sticker', retail: 300, name: DEER, first: true },
    { id: 'tanuki-sticker', kind: 'sticker', retail: 300, name: TANUKI, first: true },
    { id: 'shiba-sticker', kind: 'sticker', retail: 300, name: SHIBA, first: true },
    { id: 'bobtail-sticker', kind: 'sticker', retail: 300, name: BOBTAIL },
    { id: 'marten-sticker', kind: 'sticker', retail: 300, name: MARTEN },
    { id: 'mushroom-sticker', kind: 'sticker', retail: 300, name: MUSHROOMS, first: true },
    { id: 'graveyard-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat au cimetière', en: 'Graveyard cat', nl: 'Kerkhofkat', de: 'Friedhofskatze' }, first: true },
    { id: 'pumpkin-sticker', kind: 'sticker', retail: 300, name: PUMPKINS },
    { id: 'tea-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat à table', en: 'Tea table cat', nl: 'Kat aan tafel', de: 'Katze am Teetisch' }, first: true },
    { id: 'window-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat à la fenêtre', en: 'Window cat', nl: 'Kat voor het raam', de: 'Katze am Fenster' }, first: true },
    { id: 'bed-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat au lit', en: 'Sleepy cat', nl: 'Slapende kat', de: 'Schlafende Katze' } },
    { id: 'butterfly-sticker', kind: 'sticker', retail: 300, name: BUTTERFLY },
    { id: 'woodland-sticker', kind: 'sticker', retail: 300, name: WOODLAND },
    { id: 'flower-sticker', kind: 'sticker', retail: 300, name: FLOWERS },
    { id: 'sitting-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat assis', en: 'Sitting cat', nl: 'Zittende kat', de: 'Sitzende Katze' } },
    { id: 'walking-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat qui marche', en: 'Walking cat', nl: 'Wandelende kat', de: 'Laufende Katze' } },
    { id: 'floating-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat flottant', en: 'Floating cat', nl: 'Zwevende kat', de: 'Schwebende Katze' } },
    { id: 'fauna-sheet', kind: 'stickersheet', retail: 800, name: { fr: 'Mossy Fauna', en: 'Mossy Fauna', nl: 'Mossy Fauna', de: 'Mossy Fauna' }, first: true },
    { id: 'kitties-sheet', kind: 'stickersheet', retail: 800, name: { fr: 'Chats noirs', en: 'Black cats', nl: 'Zwarte katten', de: 'Schwarze Katzen' }, first: true },
    { id: 'fox-print', kind: 'print', retail: 500, name: FOX, first: true },
    { id: 'tanuki-print', kind: 'print', retail: 500, name: TANUKI, first: true },
    { id: 'deer-print', kind: 'print', retail: 500, name: DEER },
    { id: 'shiba-print', kind: 'print', retail: 500, name: SHIBA },
    { id: 'bobtail-print', kind: 'print', retail: 500, name: BOBTAIL },
    { id: 'marten-print', kind: 'print', retail: 500, name: MARTEN },
    { id: 'mushroom-print', kind: 'print', retail: 500, name: MUSHROOMS, first: true },
    { id: 'pumpkin-print', kind: 'print', retail: 500, name: PUMPKINS, first: true },
    { id: 'bakery-print', kind: 'print', retail: 500, name: { fr: 'Chat à la boulangerie', en: 'Bakery cat', nl: 'Bakkerijkat', de: 'Bäckereikatze' }, first: true },
    { id: 'woodland-print', kind: 'print', retail: 500, name: WOODLAND, first: true },
    { id: 'cake-print', kind: 'print', retail: 500, name: { fr: 'Chat au gâteau', en: 'Cake cat', nl: 'Taartkat', de: 'Kuchenkatze' } },
    { id: 'butterfly-print', kind: 'print', retail: 500, name: BUTTERFLY },
    { id: 'umbrella-print', kind: 'print', retail: 500, name: { fr: 'Chat au parapluie', en: 'Umbrella cat', nl: 'Paraplukat', de: 'Regenschirmkatze' } },
    { id: 'flower-print', kind: 'print', retail: 500, name: FLOWERS },
    { id: 'fox-keychain', kind: 'keychain', retail: 1200, name: FOX },
    { id: 'tanuki-keychain', kind: 'keychain', retail: 1200, name: TANUKI, first: true },
    { id: 'shiba-keychain', kind: 'keychain', retail: 1200, name: SHIBA, first: true },
    { id: 'deer-keychain', kind: 'keychain', retail: 1200, name: DEER },
    { id: 'bobtail-keychain', kind: 'keychain', retail: 1200, name: BOBTAIL },
    { id: 'marten-keychain', kind: 'keychain', retail: 1200, name: MARTEN },
    { id: 'butterfly-strap', kind: 'phonestrap', retail: 600, name: BUTTERFLY, first: true },
];

export const TERMS = {
    draft: true,
    share: .5,
    minimum: 8000,
    starter: { sticker: 5, stickersheet: 4, print: 4, keychain: 2, phonestrap: 2 },
};
