const FOX = { fr: 'Renard', en: 'Fox', nl: 'Vos', de: 'Fuchs' };
const DEER = { fr: 'Cerf', en: 'Deer', nl: 'Hert', de: 'Hirsch' };
const TANUKI = { fr: 'Tanuki', en: 'Tanuki', nl: 'Tanuki', de: 'Tanuki' };
const SHIBA = { fr: 'Shiba', en: 'Shiba', nl: 'Shiba', de: 'Shiba' };
const MUSHROOMS = { fr: 'Chat aux champignons', en: 'Mushroom cat', nl: 'Paddenstoelenkat', de: 'Pilzkatze' };

export const PRODUCTS = [
    { id: 'fox-sticker', kind: 'sticker', retail: 300, name: FOX },
    { id: 'deer-sticker', kind: 'sticker', retail: 300, name: DEER },
    { id: 'tanuki-sticker', kind: 'sticker', retail: 300, name: TANUKI },
    { id: 'shiba-sticker', kind: 'sticker', retail: 300, name: SHIBA },
    { id: 'mushroom-sticker', kind: 'sticker', retail: 300, name: MUSHROOMS },
    { id: 'graveyard-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat au cimetière', en: 'Graveyard cat', nl: 'Kerkhofkat', de: 'Friedhofskatze' } },
    { id: 'tea-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat à table', en: 'Tea table cat', nl: 'Kat aan tafel', de: 'Katze am Teetisch' } },
    { id: 'window-sticker', kind: 'sticker', retail: 300, name: { fr: 'Chat à la fenêtre', en: 'Window cat', nl: 'Kat voor het raam', de: 'Katze am Fenster' } },
    { id: 'fauna-sheet', kind: 'stickersheet', retail: 800, name: { fr: 'Mossy Fauna', en: 'Mossy Fauna', nl: 'Mossy Fauna', de: 'Mossy Fauna' } },
    { id: 'kitties-sheet', kind: 'stickersheet', retail: 800, name: { fr: 'Chats noirs', en: 'Black cats', nl: 'Zwarte katten', de: 'Schwarze Katzen' } },
    { id: 'fox-print', kind: 'print', retail: 500, name: FOX },
    { id: 'tanuki-print', kind: 'print', retail: 500, name: TANUKI },
    { id: 'mushroom-print', kind: 'print', retail: 500, name: MUSHROOMS },
    { id: 'pumpkin-print', kind: 'print', retail: 500, name: { fr: 'Chat aux citrouilles', en: 'Pumpkin cat', nl: 'Pompoenkat', de: 'Kürbiskatze' } },
    { id: 'bakery-print', kind: 'print', retail: 500, name: { fr: 'Chat à la boulangerie', en: 'Bakery cat', nl: 'Bakkerijkat', de: 'Bäckereikatze' } },
    { id: 'woodland-print', kind: 'print', retail: 500, name: { fr: 'Chat sur une souche', en: 'Woodland cat', nl: 'Boskat', de: 'Waldkatze' } },
    { id: 'tanuki-keychain', kind: 'keychain', retail: 1200, name: TANUKI },
    { id: 'shiba-keychain', kind: 'keychain', retail: 1200, name: SHIBA },
    { id: 'fox-keychain', kind: 'keychain', retail: 1200, name: FOX, soldOut: true },
    { id: 'butterfly-strap', kind: 'phonestrap', retail: 600, name: { fr: 'Chat papillon', en: 'Butterfly cat', nl: 'Vlinderkat', de: 'Schmetterlingskatze' } },
];

export const TERMS = {
    draft: true,
    share: .5,
    minimum: 8000,
    starter: { sticker: 5, stickersheet: 4, print: 4, keychain: 2, phonestrap: 2 },
};
