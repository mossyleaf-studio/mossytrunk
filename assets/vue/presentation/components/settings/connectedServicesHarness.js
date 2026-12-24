import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import common from '../../../i18n/fr/common.json';
import settings from '../../../i18n/fr/settings.json';
import ui from '../../../i18n/fr/ui.json';
import ConnectedServices from './ConnectedServices.vue';

export let host;

export const cleanup = () => {
    host.remove();
    document.body.innerHTML = '';
};

export const settle = async () => {
    for (let turn = 0; turn < 4; turn += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

export const service = (overrides = {}, connection = {}) => ({
    key: 'etsy',
    label: 'Etsy',
    authorizes: false,
    importsCatalogue: false,
    readsCatalogue: false,
    publishesReferences: false,
    publishesCatalogue: false,
    ...overrides,
    connection: { configured: true, authorized: false, accountName: null, salesContext: 'online', unknownItems: 'link_by_hand', itemsToLink: 0, ...connection },
});

export async function mount(services, props = {}) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } });
    const calls = {};
    const listeners = Object.fromEntries(
        ['edit', 'remove', 'disconnect', 'importSales', 'openItems', 'importCatalogue', 'readCatalogue', 'publishReferences', 'publishCatalogue'].map((name) => [
            `on${name[0].toUpperCase()}${name.slice(1)}`,
            (...args) => { (calls[name] ??= []).push(args); },
        ]),
    );
    createApp({ render: () => h(TooltipProvider, null, () => h(ConnectedServices, { services, ...props, ...listeners })) }).use(i18n).mount(host);
    await settle();
    return calls;
}

export const actionsOf = () => [...host.querySelectorAll('.connected-services__actions button, .connected-services__actions a')].map((node) => node.textContent.trim());
export const trigger = () => host.querySelector('button[aria-haspopup="menu"]');

export async function openMenu() {
    trigger().focus();
    trigger().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    await settle();
    return [...document.querySelectorAll('[role="menuitem"]')];
}

export const itemNamed = (items, name) => items.find((item) => item.textContent.trim() === name);

