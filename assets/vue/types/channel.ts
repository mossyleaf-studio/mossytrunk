import type { Cents } from '../composables/cents.ts';

export interface ChannelCost {
    id: string;
    label: string;
    kind: 'fixed' | 'percent';
    amount: Cents | number;
}

export interface SalesChannel {
    id: string;
    name: string;
    service: string | null;
    serviceLabel: string | null;
    kind: string;
    main: boolean;
    supplies: { id: string; name: string; variants: string[] }[];
    costs: ChannelCost[];
}
