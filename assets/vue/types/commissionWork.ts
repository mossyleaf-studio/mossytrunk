import type { ReleaseOwner } from './planning.ts';

export interface CommissionWork {
    plan: {
        days: number;
        margin: number;
        plannedDays: number;
        startDay: string;
        deliveryDay: string | null;
        start: string;
        end: string;
        afterDelivery: boolean;
        done: boolean;
    } | null;
    defaultMargin: number;
    defaultStart: string;
}

export interface CommissionWorkPayload {
    days: number;
    margin: number;
    startDay: string;
    deliveryDay: string | null;
}

export interface CommissionWorkPreview {
    plannedDays: number;
    start: string;
    end: string;
    afterDelivery: boolean;
    moved: (ReleaseOwner & { from: string; to: string })[];
    tight: (ReleaseOwner & { event: string })[];
}
