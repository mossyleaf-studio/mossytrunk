import type { AgendaGroup, AgendaItem, CommissionItem, Planning, RestockItem, StepItem } from './planning.ts';

export type AgendaEntry = (StepItem & { event: { id: string; name: string } | null }) | RestockItem | CommissionItem;

export function dueOf(item: AgendaItem): string {
    if (item.kind === 'restock') return item.orderBy;
    return item.state === 'upcoming' ? item.start : item.end;
}

export const pending = <T extends { state: string }>(items: T[]): T[] => items.filter((item) => item.state !== 'done');

export const itemKey = (item: AgendaItem): string => (item.kind === 'step' ? `${item.release.id}-${item.label}` : item.id);

export function agendaOf(planning: Planning, group: AgendaGroup): AgendaEntry[] {
    const events = new Map(planning.releases.map((release) => [release.id, release.event]));
    return planning[group].map((item): AgendaEntry => (item.kind === 'step' ? { ...item, event: events.get(item.release.id) ?? null } : item));
}
