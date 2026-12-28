import type { EventStatus } from './eventApplication.ts';
import type { ReleaseOwner } from './planning.ts';

export type OverdueKind = 'design' | 'collection' | 'commission' | 'restock';

export interface OverdueItem {
    kind: OverdueKind;
    id: string;
    name: string;
    detail: string | null;
    event: string | null;
    ownerId: string | null;
    daysLate: number;
    eventStatus: EventStatus | null;
    steps: { label: string; daysLate: number }[];
}

export interface ReplanOption {
    choice: string;
    event: string | null;
    status: EventStatus | null;
    approximate: boolean;
    day: string;
}

export interface ReplanItem {
    id: string;
    owner: ReleaseOwner;
    from: string;
    fromEvent: string | null;
    fromStatus: EventStatus | null;
    fromApproximate: boolean;
    to: string | null;
    toEvent: string | null;
    toStatus: EventStatus | null;
    toApproximate: boolean;
    options: ReplanOption[];
}

export interface ReplanPreview {
    releases: ReplanItem[];
}

export interface ReplanChoice {
    id: string;
    choice: string | null;
}
