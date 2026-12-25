import type { ChannelCost } from '../../domain/channel.ts';
import { formatCents, formatPercent } from '../../i18n/useMoney.ts';

export const COST_KINDS: { [Kind in ChannelCost['kind']]: Kind } = { fixed: 'fixed', percent: 'percent' };

export const formatCostAmount = (cost: Pick<ChannelCost, 'kind' | 'amount'>): string => (cost.kind === COST_KINDS.percent ? formatPercent(cost.amount / 10_000, 2) : formatCents(cost.amount));

export const costSummary = (costs: Pick<ChannelCost, 'kind' | 'amount'>[]): string => costs.map(formatCostAmount).join(' + ');
