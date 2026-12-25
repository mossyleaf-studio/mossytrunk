import type { SalesChannel } from './channel.ts';

export type SupplyBlocker = 'severalChannels' | 'noChannel' | 'noneOnChannel';

export const suppliesOf = (channels: SalesChannel[], channelId: string | null): SalesChannel['supplies'] => channels.find((channel) => channel.id === channelId)?.supplies ?? [];

export function suppliesTarget(orders: { id: string; channelId?: string | null }[], checkedIds: string[], channels: SalesChannel[]): { channel: SalesChannel | null; blocker: SupplyBlocker | null } {
    const checked = new Set(checkedIds);
    const channelIds = [...new Set(orders.filter((order) => checked.has(order.id)).map((order) => order.channelId ?? null))];
    if (channelIds.length > 1) return { channel: null, blocker: 'severalChannels' };
    const channel = channels.find((candidate) => candidate.id === channelIds[0]) ?? null;
    if (!channel) return { channel, blocker: 'noChannel' };
    return { channel, blocker: channel.supplies.length === 0 ? 'noneOnChannel' : null };
}
