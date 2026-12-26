import { createApp, h, nextTick, reactive, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ReleaseForm from './ReleaseForm.vue';
import { field, find, findAll, found } from '../../domHarness.ts';
import type { PlanningSettings } from '../../../domain/planning.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const settingsWith = (label: string): PlanningSettings => ({ steps: [{ label, days: 1, perDesign: false, waiting: false }], readyDaysBefore: 3, restDay: null, commissionMargin: 40 });

function open() {
    const host = document.body.appendChild(document.createElement('div'));
    const props = reactive<{ settings: PlanningSettings | null }>({ settings: null });
    const dirty = ref(false);
    const submit = vi.fn(async () => {});
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    app = createApp({ render: () => h(TooltipProvider, null, () => h(ReleaseForm, { ...props, events: [], submit, dirty: dirty.value, 'onUpdate:dirty': (value: boolean) => { dirty.value = value; } })) }).use(i18n);
    app.mount(host);
    const labels = () => findAll('.step-list-editor__label', host).map((input) => found(input, HTMLInputElement).value);
    const type = async (value: string) => {
        const input = field('.step-list-editor__label', host);
        input.value = value;
        input.dispatchEvent(new Event('input'));
        await nextTick();
    };

    return { host, props, dirty, labels, type };
}

describe('ReleaseForm default steps', () => {
    it('fills the steps that arrive after it opens, without counting as a change', async () => {
        const form = open();

        form.props.settings = settingsWith('Encrage');
        await nextTick();
        await nextTick();

        expect(form.labels()).toEqual(['Encrage']);
        expect(form.dirty.value).toBe(false);
    });

    it('takes newer settings while the steps are untouched', async () => {
        const form = open();
        form.props.settings = settingsWith('Encrage');
        await nextTick();

        form.props.settings = settingsWith('Couleur');
        await nextTick();
        await nextTick();

        expect(form.labels()).toEqual(['Couleur']);
        expect(form.dirty.value).toBe(false);
    });

    it('keeps changed steps when settings arrive again, and leaves the settings as they were', async () => {
        const form = open();
        const settings = settingsWith('Encrage');
        form.props.settings = settings;
        await nextTick();
        await form.type('Aplats');

        form.props.settings = settingsWith('Couleur');
        await nextTick();

        expect(form.labels()).toEqual(['Aplats']);
        expect(form.dirty.value).toBe(true);
        expect(settings).toEqual(settingsWith('Encrage'));
    });

    it('keeps the fields being typed in when the same settings arrive again', async () => {
        const form = open();
        form.props.settings = settingsWith('Encrage');
        await nextTick();
        const label = find('.step-list-editor__label', form.host);
        const days = field('.step-list-editor__days input', form.host);
        days.focus();
        days.value = '7';

        form.props.settings = settingsWith('Encrage');
        await nextTick();
        await nextTick();

        expect(form.host.querySelector('.step-list-editor__label')).toBe(label);
        expect(form.host.querySelector('.step-list-editor__days input')).toBe(days);
        expect(days.value).toBe('7');
        expect(document.activeElement).toBe(days);
    });
});
