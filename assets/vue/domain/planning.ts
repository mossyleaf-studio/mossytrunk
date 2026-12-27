import type { OverdueItem } from './lateWork.ts';
export type StepState = 'done' | 'late' | 'ongoing' | 'waiting' | 'upcoming';

export interface ReleaseOwner {
    kind: 'collection' | 'design';
    id: string;
    name: string;
}

export interface ScheduledStep {
    label: string;
    days: number;
    perDesign: boolean;
    waiting: boolean;
    duration: number;
    done: boolean;
    start: string;
    end: string;
    state: StepState;
}

export interface Release {
    id: string;
    owner: ReleaseOwner;
    day: string;
    event: { id: string; name: string } | null;
    past: boolean;
    tight: boolean;
    steps: ScheduledStep[];
}

export interface Restock {
    id: string;
    supplier: { id: string; name: string };
    note: string | null;
    day: string;
    event: { id: string; name: string };
    readyBy: string;
    leadDays: number;
    orderBy: string;
    ordered: boolean;
    orderedOn: string | null;
    supplierOrder: { id: string; reference: string } | null;
    state: StepState;
    past: boolean;
}

export interface RestockItem extends Restock {
    kind: 'restock';
}

export interface StepItem extends ScheduledStep {
    kind: 'step';
    release: { id: string; day: string };
    owner: ReleaseOwner;
}

export interface CommissionItem {
    kind: 'commission';
    id: string;
    title: string;
    customer: string;
    plannedDays: number;
    start: string;
    end: string;
    deliveryDay: string | null;
    afterDelivery: boolean;
    done: boolean;
    state: StepState;
}

export type AgendaItem = StepItem | RestockItem | CommissionItem;

export interface PlanningEvent {
    id: string;
    name: string;
    start: string;
    end: string;
    readyBy: string;
    readyDaysBefore: number;
}

export type AgendaGroup = 'late' | 'thisWeek' | 'later' | 'waiting';

export interface Planning {
    today: string;
    events: PlanningEvent[];
    late: AgendaItem[];
    thisWeek: AgendaItem[];
    later: AgendaItem[];
    waiting: AgendaItem[];
    releases: Release[];
    restocks: Restock[];
    commissions: CommissionItem[];
    overdue: OverdueItem[];
}

export type DesignRelease = { release: Release; inherited: true } | { release: Release | null; inherited: false };

export const releaseOf = (planning: Planning | null, kind: ReleaseOwner['kind'], id: string) => planning?.releases.find((release) => release.owner.kind === kind && release.owner.id === id) ?? null;

export type TargetMoment = 'day' | 'event';

export function targetOf(source?: Pick<Release, 'day' | 'event'> | null): { moment: TargetMoment; day: string; eventId: string } {
    return {
        moment: source?.event ? 'event' : 'day',
        day: source && !source.event ? source.day : '',
        eventId: source?.event?.id ?? '',
    };
}

export const targetPayload = (moment: TargetMoment, day: string, eventId: string) => ({
    day: moment === 'day' ? day || null : null,
    eventId: moment === 'event' ? eventId || null : null,
});

export interface PlanningStepSetting {
    label: string;
    days: number | undefined;
    perDesign: boolean;
    waiting: boolean;
}

export interface PlanningSettings {
    steps: PlanningStepSetting[];
    readyDaysBefore: number;
    restDay: number | null;
    commissionMargin: number;
}

export interface ReleasePayload {
    day: string | null;
    eventId: string | null;
    steps: (PlanningStepSetting & { done?: boolean })[];
}

export interface RestockPayload {
    supplierId: string;
    note: string | null;
    eventId: string | null;
    leadDays: number;
}

export interface EventPreparation {
    event: { id: string; name: string; start: string; end: string };
    readyBy: string;
    readyDaysBefore: number;
    releases: Release[];
    restocks: Restock[];
}
