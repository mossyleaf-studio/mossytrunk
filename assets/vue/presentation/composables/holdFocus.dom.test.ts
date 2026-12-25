import { afterEach, describe, expect, it } from 'vitest';
import { holdFocus, openerOf } from './holdFocus.ts';
import { ignoreWhenUnavailable } from './unavailableClick.ts';

const byId = (id: string) => document.getElementById(id) as HTMLElement;

function page(html: string) {
    document.body.innerHTML = html;
}

const ROWS = '<main><button id="outside">Ajouter</button><ul><li id="one"><button id="edit-one">Modifier</button><button id="delete-one">Supprimer</button></li><li id="two"><button id="edit-two">Modifier</button><button id="delete-two">Supprimer</button></li></ul></main>';

function lose(id: string, change: () => void) {
    byId(id).focus();
    const giveBack = holdFocus(byId(id));
    change();
    (document.activeElement as HTMLElement).blur();
    giveBack();
    return document.activeElement?.id;
}

afterEach(() => { document.body.innerHTML = ''; });

describe('holdFocus', () => {
    it('gives focus back to the control that still stands', () => {
        page(ROWS);
        expect(lose('delete-one', () => {})).toBe('delete-one');
    });

    it('goes to the same button of the next row when its row is gone', () => {
        page(ROWS);
        expect(lose('delete-one', () => byId('one').remove())).toBe('delete-two');
    });

    it('goes to the previous row when the last one is gone', () => {
        page(ROWS);
        expect(lose('delete-two', () => byId('two').remove())).toBe('delete-one');
    });

    it('goes to the nearest control of the block around when no row is left', () => {
        page(ROWS);
        expect(lose('delete-one', () => document.querySelector('ul')?.remove())).toBe('outside');
    });

    it('goes to the control that took the place of the one used', () => {
        page('<div><button id="plan">Planifier</button></div>');
        expect(lose('plan', () => byId('plan').replaceWith(Object.assign(document.createElement('button'), { id: 'edit' })))).toBe('edit');
    });

    const waiting = '<button id="waiting" class="waiting">1 article à associer</button>';
    const service = (name: string, more = '') => `<li id="${name}" class="service"><p class="options">${more}</p><div class="actions"><button id="import-${name}" class="button">Importer</button><button id="more-${name}" class="button" aria-haspopup="menu">Plus</button><input id="file-${name}" type="file" tabindex="-1"></div></li>`;

    it.each([['the one gone', waiting, ''], ['the next one', '', waiting]])('goes to the same button of the next row when only %s has one more', (_case, first, second) => {
        page(`<ul>${service('etsy', first)}${service('sumup', second)}</ul>`);
        expect(lose('more-etsy', () => byId('etsy').remove())).toBe('more-sumup');
    });

    it('never lands on a control out of the Tab order', () => {
        page('<div><button id="gone">Retirer</button><input type="file" tabindex="-1"><button id="skipped" tabindex="-1">Aide</button></div><button id="next">Ajouter</button>');
        expect(lose('gone', () => byId('gone').remove())).toBe('next');
    });

    it('never moves focus the user has put on another control', () => {
        page(ROWS);
        const giveBack = holdFocus(byId('delete-one'));
        byId('outside').focus();
        giveBack();
        expect(document.activeElement?.id).toBe('outside');
    });

    it('goes to the previous row, not to what follows the rows, when the last one is gone', () => {
        page('<ul><li><button id="first">Retirer</button></li><li id="last"><button id="second">Retirer</button></li><li class="clear"><button id="clear">Tout effacer</button></li></ul>');
        expect(lose('second', () => byId('last').remove())).toBe('first');
    });

    it('keeps the position in the row when other rows hold controls it cannot use', () => {
        const row = (n: number) => `<li id="row-${n}"><button id="less-${n}" disabled>Moins</button><button id="name-${n}">Nom</button><button id="delete-${n}">Retirer</button></li>`;
        page(`<ul>${row(1)}${row(2)}${row(3)}</ul>`);
        expect(lose('delete-1', () => byId('row-1').remove())).toBe('delete-2');
    });

    it('passes over a row that is still fading out', () => {
        page(ROWS);
        expect(lose('delete-one', () => byId('one').classList.add('lines-leave-active'))).toBe('delete-two');
    });

    it('leaves the button that still has focus in a row fading out', () => {
        page(ROWS);
        byId('delete-one').focus();
        const giveBack = holdFocus(byId('delete-one'));
        byId('one').classList.add('lines-leave-active');
        giveBack();
        expect(document.activeElement?.id).toBe('delete-two');
    });

    it('takes the pop-in itself holding focus for a loss', () => {
        page(`<div id="panel" tabindex="-1">${ROWS}</div>`);
        byId('panel').setAttribute('role', 'dialog');
        byId('delete-one').focus();
        const giveBack = holdFocus(byId('delete-one'));
        byId('one').remove();
        byId('panel').focus();
        giveBack();
        expect(document.activeElement?.id).toBe('delete-two');
    });

    it('takes a menu item for the button that opened its menu', () => {
        page('<button id="actions">Actions</button><div role="menu" aria-labelledby="actions"><button id="item">Supprimer</button></div>');
        expect(openerOf(byId('item'))?.id).toBe('actions');
    });
});

describe('ignoreWhenUnavailable', () => {
    it('stops the click of a button that only looks disabled, form submission included', () => {
        const form = document.createElement('form');
        form.innerHTML = '<button id="save" aria-disabled="true">Enregistrer</button>';
        document.body.append(form);
        let submits = 0;
        let clicks = 0;
        form.addEventListener('submit', (event) => { event.preventDefault(); submits += 1; });
        byId('save').addEventListener('click', ignoreWhenUnavailable, true);
        byId('save').addEventListener('click', () => { clicks += 1; });
        byId('save').click();
        expect([submits, clicks]).toEqual([0, 0]);
    });
});
