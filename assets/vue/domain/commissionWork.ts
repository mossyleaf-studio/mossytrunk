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
    days: number | undefined;
    margin: number | undefined;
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

export function plannedDays(days: number, margin: number): number {
    const halves = days * 2;
    const scaled = halves * (100 + margin);
    return Math.max(halves, ((scaled - (scaled % 200)) / 200) * 2) / 2;
}
