import { createApp, h, nextTick, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import common from '../../../i18n/fr/common.json';
import settings from '../../../i18n/fr/settings.json';
import ui from '../../../i18n/fr/ui.json';
import ConnectedServices from './ConnectedServices.vue';
import type { Service, ServiceConnection } from '../../../domain/service.ts';
import { present } from '../../../domain/present.ts';
import { find, findAll, textOf, withText } from '../../domHarness.ts';

export let host: HTMLElement;
let app: App;

export const cleanup = () => {
    app.unmount();
    host.remove();
    document.body.innerHTML = '';
};

export const settle = async () => {
    for (let turn = 0; turn < 4; turn += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

export const service = (overrides: Partial<Service> = {}, connection: Partial<ServiceConnection> = {}): Service => ({
    key: 'etsy',
    label: 'Etsy',
    summary: '',
    instructions: null,
    fields: [],
    defaultSalesContext: 'online',
    defaultUnknownItems: 'link_by_hand',
    exportsCatalogue: false,
    authorizes: false,
    importsCatalogue: false,
    readsCatalogue: false,
    publishesReferences: false,
    publishesCatalogue: false,
    ...overrides,
    connection: { values: {}, configured: true, authorized: false, accountName: null, salesContext: 'online', unknownItems: 'link_by_hand', itemsToLink: 0, ...connection },
});

type Props = Partial<InstanceType<typeof ConnectedServices>['$props']>;

export async function mount(services: Service[], props: Props = {}) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, settings, ui } } });
    const calls: Record<string, unknown[][]> = {};
    const listeners = Object.fromEntries(
        ['edit', 'remove', 'disconnect', 'importSales', 'openItems', 'importCatalogue', 'readCatalogue', 'publishReferences', 'publishCatalogue'].map((name) => [
            `on${present(name[0]).toUpperCase()}${name.slice(1)}`,
            (...args: unknown[]) => { (calls[name] ??= []).push(args); },
        ]),
    );
    app = createApp({ render: () => h(TooltipProvider, null, () => h(ConnectedServices, { services, ...props, ...listeners })) }).use(i18n);
    app.mount(host);
    await settle();
    return calls;
}

export const actionsOf = () => findAll('.connected-services__actions button, .connected-services__actions a', host).map(textOf);
export const trigger = () => find('button[aria-haspopup="menu"]', host);

export async function openMenu() {
    trigger().focus();
    trigger().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    await settle();
    return findAll('[role="menuitem"]');
}

export const itemNamed = (items: HTMLElement[], name: string) => withText(items, name);
