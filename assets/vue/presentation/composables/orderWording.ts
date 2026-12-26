import { t } from '../../i18n/index.ts';
import { formatCents } from '../../i18n/useMoney.ts';
import type { Order } from '../../domain/order.ts';
import { returnedUnitsOf } from '../../domain/orderUnits.ts';
import type { SupplyBlocker } from '../../domain/supplies.ts';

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
