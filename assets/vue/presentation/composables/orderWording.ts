import { t } from '../../i18n/index.ts';
import { formatCents } from '../../i18n/useMoney.ts';
import type { Order, OrderSummary } from '../../domain/order.ts';
import { returnedUnitsOf } from '../../domain/orderUnits.ts';
import type { SupplyBlocker } from '../../domain/supplies.ts';

export const placeOf = (order: OrderSummary) => order.eventName ?? (order.source === 'manual' ? (order.channelName ?? t('orders.outsideEvents')) : t('orders.shop', { source: order.sourceLabel }));
export const dayKey = (order: OrderSummary) => `${order.placedAt.slice(0, 10)}|${order.eventId ?? order.channelId ?? order.source}`;

const SUPPLY_BLOCKERS = {
    severalChannels: 'orders.supplies.severalChannels',
    noChannel: 'orders.supplies.noChannel',
    noneOnChannel: 'orders.supplies.noneOnChannel',
};

export const supplyBlockerLabel = (blocker: SupplyBlocker | null, channel?: string): string | null => (blocker ? t(SUPPLY_BLOCKERS[blocker], { channel }) : null);

export function refundConsequenceOf(order: Order): string {
    const items = returnedUnitsOf(order.lines);
    const amount = formatCents(order.total);
    return items ? t('orders.detail.refundConsequence', { amount, count: items }, items) : t('orders.detail.refundConsequenceNone', { amount });
}
