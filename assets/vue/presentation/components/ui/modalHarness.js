import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import common from '../../../i18n/fr/common.json';
import products from '../../../i18n/fr/products.json';
import ui from '../../../i18n/fr/ui.json';
import BaseModal from './BaseModal.vue';

let app;

export function unmountModal() {
    app.unmount();
    document.body.innerHTML = '';
}

export const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
};

export async function popIn(content) {
    document.body.dataset.locale = 'fr';
    const host = document.createElement('div');
    document.body.append(host);
    const open = ref(true);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, products, ui } } });
    const modal = () => h(BaseModal, { title: 'Prix', open: open.value, 'onUpdate:open': (value) => { open.value = value; } }, content);
    app = createApp({ render: () => h(TooltipProvider, { delayDuration: 0 }, modal) }).use(i18n);
    app.mount(host);
    await settle();
    return open;
}

export const focus = (selector) => {
    const element = document.querySelector(selector);
    element.focus();
    return element;
};

export const pressEscape = async (element = document.activeElement) => {
    element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    await settle();
    await settle();
};

export const question = () => document.querySelector('[role="alertdialog"]');
