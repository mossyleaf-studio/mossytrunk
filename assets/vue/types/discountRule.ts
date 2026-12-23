export interface DiscountRuleTarget {
    kind: 'category' | 'format' | 'product';
    id: string;
    name: string;
    variant: string | null;
    collectionId: string | null;
    collectionName: string | null;
}

export interface DiscountRule {
    id: string;
    name: string;
    status: string;
    conditions: { quantity: number; targets: DiscountRuleTarget[] }[];
    action: { kind: string; value: number };
    startsOn: string | null;
    endsOn: string | null;
    manual: boolean;
}
