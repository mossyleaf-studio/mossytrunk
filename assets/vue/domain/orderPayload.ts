import type { Cents } from './cents.ts';

export interface RequestedLine {
    productId: string;
    variant: string | null;
    quantity: number;
}

export interface OrderPayload {
    placedAt: string;
    lines: RequestedLine[];
    discountRuleIds: string[];
    channelId: string | null;
    eventId: string | null;
    note: string;
}

export interface SupplyLinePayload {
    supplyId: string;
    variant: string | null;
    quantity: number;
}

export interface SuppliesPayload {
    supplies: SupplyLinePayload[];
}

export interface SplitLinePayload {
    lines: RequestedLine[];
    alongWith: string[];
}

export interface IdentifyLinePayload {
    productId: string;
    variant: string | null;
}

export interface PostagePayload {
    postage: Cents;
}

export interface NotePayload {
    note: string;
}

export interface GrantDiscountPayload {
    ruleId: string;
}
