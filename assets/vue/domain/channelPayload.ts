import type { Cents } from './cents.ts';
import type { ChannelCost } from './channel.ts';

export interface ChannelPayload {
    name: string;
    kind: string;
    service: string | null;
}

export interface ChannelCostPayload {
    label: string;
    kind: ChannelCost['kind'];
    amount: Cents | number | null;
}
