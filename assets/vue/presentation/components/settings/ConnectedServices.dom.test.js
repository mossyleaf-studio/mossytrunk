import { afterEach, describe, expect, it, vi } from 'vitest';
import { actionsOf, cleanup, host, itemNamed, mount, openMenu, service, settle } from './connectedServicesHarness.js';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
});

describe('ConnectedServices', () => {
    it.each([
        ['incomplete', service({}, { configured: false }), ['Compléter les accès', 'Plus']],
        ['not authorized', service({ authorizes: true }), ['Connecter', 'Plus']],
        ['authorized', service({ authorizes: true }, { authorized: true }), ['Importer les ventes', 'Plus']],
        ['ready without sign-in', service(), ['Importer les ventes', 'Plus']],
    ])('shows the one action a service needs when it is %s, then the Plus menu', async (_state, given, expected) => {
        await mount([given]);
        expect(actionsOf()).toEqual(expected);
    });

    it('sends the incomplete service to its edit dialog and the other to its sign-in', async () => {
        const calls = await mount([service({}, { configured: false })]);
        host.querySelector('.connected-services__actions button').click();
        expect(calls.edit).toHaveLength(1);
        cleanup();

        await mount([service({ authorizes: true })]);
        expect(host.querySelector('.connected-services__actions a').getAttribute('href')).toBe('/settings/etsy/connect');
    });

    it('writes the options as one muted line with the items to link as a link', async () => {
        const calls = await mount([service({}, { itemsToLink: 1 })]);
        const line = host.querySelector('.connected-services__options');
        expect(line.textContent.replace(/\s+/g, ' ').trim()).toBe('Ventes en ligne · article inconnu : me demander · 1 article à associer');
        line.querySelector('button').click();
        expect(calls.openItems).toHaveLength(1);
    });

    it('says an action started from the menu is running on the row', async () => {
        await mount([service({ importsCatalogue: true })], { importing: 'etsy' });
        expect(host.querySelector('[role="status"]').textContent).toContain('Import du catalogue');
    });

    it('opens the file picker from the menu click and hands the chosen file over', async () => {
        const calls = await mount([service({ key: 'sumup', label: 'SumUp', importsCatalogue: true })]);
        const picker = vi.spyOn(HTMLInputElement.prototype, 'click').mockImplementation(() => {});
        itemNamed(await openMenu(), 'Importer le catalogue').click();
        await settle();
        expect(picker).toHaveBeenCalledTimes(1);

        const input = host.querySelector('input[type="file"]');
        const file = new File(['a'], 'sumup.csv', { type: 'text/csv' });
        Object.defineProperty(input, 'files', { value: [file] });
        input.dispatchEvent(new Event('change'));
        expect(calls.importCatalogue[0][1]).toBe(file);
    });
});
