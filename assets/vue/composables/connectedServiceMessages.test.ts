import { describe, expect, it, vi } from 'vitest';

vi.mock('../i18n/index.js', () => ({
    t: (key: string, params: unknown, count?: number) => `${key}|${JSON.stringify(typeof params === 'object' ? params : { count: params })}${count === undefined ? '' : `#${count}`}`,
}));

const { catalogueImportedMessage, cataloguePublishedMessage, connectionOutcome, referencesPublishedMessage } = await import('./connectedServiceMessages.ts');

describe('connectionOutcome', () => {
    it('maps the outcomes to a tone', () => {
        expect(connectionOutcome('connected', 'Etsy')?.tone).toBe('success');
        expect(connectionOutcome('refused', 'Etsy')?.tone).toBe('error');
        expect(connectionOutcome('unavailable', 'Etsy')?.tone).toBe('error');
    });

    it('ignores an unknown outcome', () => {
        expect(connectionOutcome('weird', 'Etsy')).toBeNull();
    });

    it('names the service, or a generic one', () => {
        expect(connectionOutcome('error', 'Etsy')?.message).toContain('"label":"Etsy"');
        expect(connectionOutcome('error', null)?.message).toContain('settings.services.someService');
    });
});

describe('messages', () => {
    it('adds the optional catalogue import sentences only when there is something to say', () => {
        const none = catalogueImportedMessage({ label: 'SumUp' }, { itemsLinked: 2, itemsRead: 3, productsCreated: 0, itemsToLink: 0 });
        expect(none).not.toContain('catalogueCreated');
        expect(none).not.toContain('catalogueToLink');
        const both = catalogueImportedMessage({ label: 'SumUp' }, { itemsLinked: 2, itemsRead: 3, productsCreated: 1, itemsToLink: 1 });
        expect(both).toContain('catalogueCreated');
        expect(both).toContain('catalogueToLink');
    });

    it('reports published references', () => {
        expect(referencesPublishedMessage({ label: 'Etsy' }, { itemsLinked: 4, listingsUpdated: 2 })).toContain('referencesPublished');
    });

    it('announces the products created from the sales of the shop', () => {
        const message = cataloguePublishedMessage({
            sales: { leftOut: [], salesUnreadable: 0, unreadableReferences: [], ordersImported: 2, productsCreated: 2 },
            catalogue: { label: 'Site', created: 2, updated: 0, retired: 0, products: 2 },
        });
        expect(message).toContain('catalogueSalesProductsCreated|{"count":2}');
    });

    it('reports a catalogue publication with its sales', () => {
        const message = cataloguePublishedMessage({
            sales: { leftOut: ['ML-1', 'ML-2'], salesUnreadable: 1, unreadableReferences: ['ML-2'], ordersImported: 3, productsCreated: 0 },
            catalogue: {
                label: 'Site', created: 1, updated: 0, retired: 0, products: 5,
            },
        });
        expect(message).toContain('catalogueNewHidden');
        expect(message).toContain('catalogueSalesImported');
        expect(message).toContain('catalogueSalesNotImported|{"count":2}');
        expect(message).not.toContain('catalogueSalesUnprotected');
        expect(message).not.toContain('catalogueSalesProductsCreated');
    });

    it('warns that the units of an order that cannot be named are not protected', () => {
        const message = cataloguePublishedMessage({
            sales: { leftOut: [], salesUnreadable: 2, unreadableReferences: ['ML-1'], ordersImported: 0, productsCreated: 0 },
            catalogue: {
                label: 'Site', created: 0, updated: 1, retired: 0, products: 1,
            },
        });
        expect(message).toContain('catalogueSalesUnprotected|{"count":1}');
        expect(message).not.toContain('catalogueSalesNotImported');
    });
});
