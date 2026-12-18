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
    steps: ScheduledStep[];
}

export interface Restock {
    kind: 'restock';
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

export interface StepItem extends ScheduledStep {
    kind: 'step';
    release: { id: string; day: string };
    owner: ReleaseOwner;
}

export type AgendaItem = StepItem | Restock;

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
}

export type DesignRelease = { release: Release; inherited: true } | { release: Release | null; inherited: false };

export interface PlanningStepSetting {
    label: string;
    days: number;
    perDesign: boolean;
    waiting: boolean;
}

export interface PlanningSettings {
    steps: PlanningStepSetting[];
    readyDaysBefore: number;
    restDay: number | null;
}

export interface EventPreparation {
    event: { id: string; name: string; start: string; end: string };
    readyBy: string;
    readyDaysBefore: number;
    releases: Release[];
    restocks: Restock[];
}
