import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, itemNamed, mount, openMenu, service, settle, trigger } from './connectedServicesHarness.ts';
import { find, findAll, textOf, withText } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(cleanup);

const namesOf = (items: HTMLElement[]) => items.map(textOf);

describe('ConnectedServices menu', () => {
    it('holds Articles, Modifier and the deletion for any service', async () => {
        await mount([service()]);
        expect(namesOf(await openMenu())).toEqual(['Articles', 'Modifier', 'Supprimer']);
    });

    it('adds every action the service allows, the deletion last and in red', async () => {
        await mount([service({ authorizes: true, importsCatalogue: true, readsCatalogue: true, publishesReferences: true, publishesCatalogue: true }, { authorized: true })]);
        const items = await openMenu();
        expect(namesOf(items)).toEqual([
            'Articles',
            'Importer le catalogue',
            'Importer le catalogue',
            'Écrire les références sur Etsy',
            'Publier le catalogue',
            'Modifier',
            'Déconnecter',
            'Supprimer',
        ]);
        expect(present(items.at(-1)).className).toContain('row-actions__item--danger');
    });

    it('drops the actions that need a sign-in while the service is not authorized', async () => {
        await mount([service({ authorizes: true, publishesReferences: true, publishesCatalogue: true, readsCatalogue: true })]);
        expect(namesOf(await openMenu())).toEqual(['Articles', 'Modifier', 'Supprimer']);
    });

    it('runs a plain action at once and asks before a confirmed one', async () => {
        const calls = await mount([service({ authorizes: true, publishesReferences: true }, { authorized: true })]);
        itemNamed(await openMenu(), 'Articles').click();
        await settle();
        expect(calls['openItems']).toHaveLength(1);

        itemNamed(await openMenu(), 'Écrire les références sur Etsy').click();
        await settle();
        expect(calls['publishReferences']).toBeUndefined();
        withText(findAll('[role="alertdialog"] button'), 'Écrire les références').click();
        await settle();
        expect(calls['publishReferences']).toHaveLength(1);
    });

    it('disables the catalogue actions of a service while one runs', async () => {
        await mount(
            [service({ authorizes: true, importsCatalogue: true, readsCatalogue: true, publishesCatalogue: true }, { authorized: true })],
            { importing: 'etsy', publishing: 'etsy' },
        );
        const items = await openMenu();
        const disabled = items.filter((item) => item.hasAttribute('data-disabled')).map(textOf);
        expect(disabled).toEqual(['Importer le catalogue', 'Importer le catalogue', 'Publier le catalogue']);
    });

    it('returns focus to Plus when a confirmation is cancelled', async () => {
        await mount([service({ authorizes: true }, { authorized: true })]);
        itemNamed(await openMenu(), 'Déconnecter').click();
        await settle();
        find('[role="alertdialog"] button').click();
        await settle();

        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
        expect(document.activeElement).toBe(trigger());
    });
});
