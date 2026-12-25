import { createApp, h, nextTick, reactive, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import messages from '../../../i18n/fr/import.json';
import ImportProblem from './ImportProblem.vue';

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

async function closeWithKeyboard(message: string) {
    const close = [...document.querySelectorAll('.callout')].find((callout) => callout.textContent?.includes(message))?.querySelector('button') as HTMLButtonElement;
    close.focus();
    close.click();
    await nextTick();
    await nextTick();
}

describe('ImportProblem', () => {
    it('leaves the focus on the other message, then on what follows, when closed', async () => {
        const shown = reactive(['SumUp', 'Etsy']);
        const problem = (message: string) => h(ImportProblem, { key: message, problem: { message, dates: [], refused: [] }, onDismiss: () => shown.splice(shown.indexOf(message), 1) });
        const host = document.createElement('div');
        document.body.append(host);
        app = createApp({ render: () => h('main', [...shown.map(problem), h('input', { id: 'search' })]) })
            .use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { import: messages } } }));
        app.mount(host);

        await closeWithKeyboard('SumUp');
        expect(document.activeElement?.closest('.callout')?.textContent ?? '').toContain('Etsy');

        await closeWithKeyboard('Etsy');
        expect(document.activeElement?.id).toBe('search');
    });
});
