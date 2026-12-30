import { createApp, h, nextTick, ref, type VNodeChild } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import ui from '../../../i18n/fr/ui.json';
import FormField from './FormField.vue';
import { find } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

let host: HTMLElement;

afterEach(() => host.remove());

async function mount(props: InstanceType<typeof FormField>['$props'], slots: () => VNodeChild = () => h('input')) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
    createApp({ render: () => h(FormField, props, { default: slots }) }).use(i18n).mount(host);
    await nextTick();
}

describe('FormField', () => {
    it('puts the label line above the control with the aside and the optional marker', async () => {
        await mount({ label: 'Prix', aside: 'principal', optional: true });
        const field = find('.form-field', host);
        expect(present(field.children[0]).classList.contains('form-field__line')).toBe(true);
        expect(present(field.children[1]).classList.contains('form-field__control')).toBe(true);
        expect(find('.form-field__line', field).textContent.replace(/\s+/g, ' ')).toBe('Prix facultatif principal');
    });

    it('puts a below aside on its own line of the label row', async () => {
        await mount({ label: 'Prix', aside: 'principal', asideBelow: true });
        const aside = find('.form-field__line .form-field__aside', host);
        expect(aside.classList.contains('form-field__aside--below')).toBe(true);
        expect(aside.textContent).toBe('principal');
    });

    it('keeps the aside inside the accessible name of a label field', async () => {
        await mount({ label: 'Prix Etsy', aside: 'suit Marchés' });
        expect(find('label', host).textContent).toContain('suit Marchés');
    });

    it('keeps the name of a group whose label is hidden', async () => {
        await mount({ as: 'group', label: 'Prix', hideLabel: true });
        const group = find('[role="group"]', host);
        expect(find(`#${group.getAttribute('aria-labelledby')}`, host).textContent).toBe('Prix');
        expect(host.querySelector('.form-field__line')).toBeNull();
    });

    it('describes a group by its aside, then its hint', async () => {
        await mount({ as: 'group', label: 'Prix', aside: 'principal', hint: 'Aide' });
        const group = find('[role="group"]', host);
        const [asideId, hintId] = present(group.getAttribute('aria-describedby') ?? undefined).split(' ');
        expect(find(`#${asideId}`, host).textContent).toBe('principal');
        expect(find(`#${hintId}`, host).textContent).toBe('Aide');
    });

    it('drops the hint from the description when an error replaces it', async () => {
        await mount({ as: 'group', label: 'Prix', aside: 'principal', hint: 'Aide', error: 'Invalide' });
        const group = find('[role="group"]', host);
        expect(present(group.getAttribute('aria-describedby') ?? undefined).split(' ')).toHaveLength(1);
    });

    it('describes nothing without aside nor hint', async () => {
        await mount({ as: 'group', label: 'Prix' });
        expect(find('[role="group"]', host).hasAttribute('aria-describedby')).toBe(false);
    });

    it('follows an aside slot that appears and disappears after mount', async () => {
        const withAside = ref(false);
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
        createApp({
            render: () => h(FormField, { as: 'group', label: 'Prix' }, {
                default: () => h('input'),
                ...(withAside.value ? { aside: () => 'créer' } : {}),
            }),
        }).use(i18n).mount(host);
        await nextTick();
        expect(host.querySelector('.form-field__aside')).toBeNull();
        withAside.value = true;
        await nextTick();
        const group = find('[role="group"]', host);
        expect(find('.form-field__aside', host).textContent).toBe('créer');
        expect(group.getAttribute('aria-describedby')).toBe(find('.form-field__aside', host).id);
        withAside.value = false;
        await nextTick();
        expect(host.querySelector('.form-field__aside')).toBeNull();
        expect(group.hasAttribute('aria-describedby')).toBe(false);
    });
});
