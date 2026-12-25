import { describe, expect, it } from 'vitest';
import { suppliesOf, suppliesTarget } from './supplies.ts';

const channel = (id: string, supplies: string[]) => ({
    id, name: id, service: null, serviceLabel: null, kind: 'market', main: false, costs: [],
    supplies: supplies.map((supply) => ({ id: supply, name: supply, variants: [] })),
});
const channels = [channel('fair', ['bag']), channel('shop', [])];
const orders = [{ id: 'a', channelId: 'fair' }, { id: 'b', channelId: 'fair' }, { id: 'c', channelId: 'shop' }, { id: 'd', channelId: null }];

describe('suppliesTarget', () => {
    it('is the channel common to the ticked orders', () => {
        expect(suppliesTarget(orders, ['a', 'b'], channels)).toEqual({ channel: channels[0], blocker: null });
    });

    it('says why supplies cannot be added', () => {
        expect(suppliesTarget(orders, ['a', 'c'], channels).blocker).toBe('severalChannels');
        expect(suppliesTarget(orders, ['d'], channels).blocker).toBe('noChannel');
        expect(suppliesTarget(orders, [], channels).blocker).toBe('noChannel');
        expect(suppliesTarget(orders, ['c'], channels)).toEqual({ channel: channels[1], blocker: 'noneOnChannel' });
    });
});

describe('suppliesOf', () => {
    it('is empty without a channel', () => {
        expect(suppliesOf(channels, 'fair').map(({ id }) => id)).toEqual(['bag']);
        expect(suppliesOf(channels, null)).toEqual([]);
    });
});
