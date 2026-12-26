import { createApp, h, type Component } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import events from '../../i18n/fr/events.json';
import sheet from '../../i18n/fr/reports-sheet.json';
import { toCents } from '../../domain/cents.ts';
import type { ReportedProduct } from '../../domain/productReport.ts';
import DesignRows from './designs/DesignRows.vue';
import EventForm from './events/EventForm.vue';
import ProductSheet from './reports/ProductSheet.vue';
import VerdictBadge from './reports/VerdictBadge.vue';

vi.mock('../../i18n/index.ts', () => ({ t: (key: string) => key }));

document.body.dataset['locale'] = 'fr';

afterEach(() => {
    document.body.innerHTML = '';
});

const textOf = (component: Component, props: Record<string, unknown>) => {
    const host = document.body.appendChild(document.createElement('div'));
    createApp({ render: () => h(TooltipProvider, null, { default: () => h(component, props) }) }).use(createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: { events, 'reports-sheet': sheet } } })).mount(host);
    return host;
};

const zero = toCents(0);
const archived: ReportedProduct = {
    id: 'p', name: 'Renard', categoryId: 'c', categoryName: 'Stickers', units: 1, fullPriceUnits: 1, discountedUnits: 0, gross: zero, discountedGross: zero, discount: zero, revenue: zero, cost: zero, margin: zero, unknownCost: false, onHand: 0,
};

describe('a converted component with a prop left out', () => {
    it('opens a new event on creation', () => {
        expect(textOf(EventForm, { submit: () => Promise.resolve() }).querySelector('button[type="submit"]')?.textContent).toContain('Créer');
    });

    it('says an archived product is archived', () => {
        expect(textOf(ProductSheet, { product: archived }).textContent).toContain('archivé');
    });

    it('shows no group heading over designs given without groups', () => {
        const design = { id: 'd', name: 'Renard', status: 'in_progress', current: false, renditions: [], variants: [], archivedVariants: [], collection: null };
        const host = textOf(DesignRows, { designs: [design] });
        expect(host.querySelector('.design-rows__band')).toBeNull();
        expect(host.textContent).toContain('Renard');
    });

    it('explains a verdict on request when tip is left out', () => {
        expect(textOf(VerdictBadge, { verdict: 'keep' }).querySelector('.verdict-badge[tabindex="0"]')).not.toBeNull();
    });
});
