import { createApp, h, nextTick, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import events from '../../../i18n/fr/events.json';
import type { EventDetail, EventPayload } from '../../../domain/event.ts';
import EventForm from './EventForm.vue';
import ExactDaysForm from './ExactDaysForm.vue';
import { find, findAll } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

document.body.dataset['locale'] = 'fr';

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const stored = (status: EventDetail['status']) => ({
    name: 'Japan Expo', location: 'Lille', startDate: '2027-04-24', endDate: '2027-04-25', approximate: false, readyDaysBefore: null,
    status, opensOn: null, closing: 'day', closesOn: '2027-03-01', applicationLink: null, priority: 0, attendance: null, notes: null,
}) as EventDetail;

function mount(status: EventDetail['status'], submit: (payload: EventPayload) => Promise<unknown>, changes: Partial<EventDetail> = {}) {
    const host = document.body.appendChild(document.createElement('div'));
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: { events } } });
    app = createApp({ render: () => h(TooltipProvider, null, { default: () => h(EventForm, { event: { ...stored(status), ...changes }, submit }) }) }).use(i18n);
    app.mount(host);

    return host;
}

async function choose(host: HTMLElement, value: string) {
    host.querySelector<HTMLElement>(`[role="radio"][value="${value}"]`)?.click();
    await nextTick();
}

async function save(host: HTMLElement) {
    host.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }));
    await new Promise((resolve) => setTimeout(resolve));
}

describe('EventForm', () => {
    it.each([
        ['refused', ['confirmed', 'unconfirmed'], 'refused'],
        ['confirmed', ['unconfirmed'], 'to_apply'],
    ] as const)('saves a %s event after switching its participation', async (status, choices, saved) => {
        const submit = vi.fn(() => Promise.resolve());
        const host = mount(status, submit);
        for (const choice of choices) await choose(host, choice);
        await save(host);

        expect(submit).toHaveBeenCalledWith(expect.objectContaining({ status: saved }));
    });

    it('shows the application of a confirmed event refused for its closing day', async () => {
        const host = mount('confirmed', () => Promise.reject(Object.assign(new Error('refused'), { fieldErrors: { closesOn: 'Fermeture trop tardive' } })));
        expect(host.textContent).not.toContain(events.form.application);
        await save(host);

        expect(host.textContent).toContain(events.form.application);
        expect(host.textContent).toContain('Fermeture trop tardive');
    });

    it.each(['accepted', 'refused'])('locks its dates while a save is %s, then unlocks and keeps them', async (outcome) => {
        let answer = () => {};
        const submit = vi.fn(() => new Promise<void>((resolve, reject) => { answer = () => (outcome === 'accepted' ? resolve() : reject(new Error('refused'))); }));
        const host = mount('to_apply', submit, { opensOn: '2027-02-01' });
        expect(findAll('.date-picker__clear', host).length).toBeGreaterThan(0);
        const day = () => find('.date-picker__segment', host);
        const shown = day().textContent;
        day().focus();
        await save(host);

        expectLocked(host);
        day().dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
        await nextTick();
        expect(day().textContent).toBe(shown);
        const elsewhere = document.body.appendChild(document.createElement('button'));
        elsewhere.focus();
        elsewhere.remove();

        answer();
        await new Promise((resolve) => setTimeout(resolve));

        expect(day().getAttribute('tabindex')).toBe('0');
        expect(day().textContent).toBe(shown);
        if (outcome === 'accepted') expect(document.activeElement).toBe(day());
    });
});

function expectLocked(host: HTMLElement) {
    const segments = findAll('.date-picker__segment', host);
    expect(segments.length).toBeGreaterThan(0);
    for (const segment of segments) {
        expect(segment.getAttribute('contenteditable')).toBe('false');
        expect(segment.hasAttribute('tabindex')).toBe(false);
    }
    for (const opener of findAll('button.date-picker__trigger', host)) expect(opener.matches(':disabled')).toBe(true);
}

describe('ExactDaysForm', () => {
    it('locks the exact days while it saves', async () => {
        const host = document.body.appendChild(document.createElement('div'));
        app = createApp({ render: () => h(ExactDaysForm, { submit: () => new Promise(() => {}) }) })
            .use(createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: {} } }));
        app.mount(host);
        await save(host);

        expectLocked(host);
    });
});
