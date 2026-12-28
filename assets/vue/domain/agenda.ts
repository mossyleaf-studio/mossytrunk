import type { AgendaGroup, AgendaItem, CommissionItem, Planning, RestockItem, StepItem } from './planning.ts';
import type { EventRef } from './eventApplication.ts';

export type AgendaEntry = (StepItem & { event: EventRef | null }) | RestockItem | CommissionItem;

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

export type AgendaLists = Record<AgendaGroup, AgendaEntry[]>;

export interface KeptRow { entry: AgendaEntry; before: string[] }

export interface HeldRow extends KeptRow { group: AgendaGroup }

export const AGENDA_GROUPS: readonly AgendaGroup[] = ['late', 'thisWeek', 'waiting', 'later'];

export const agendaLists = <T>(build: (group: AgendaGroup) => T): Record<AgendaGroup, T> => ({ late: build('late'), thisWeek: build('thisWeek'), waiting: build('waiting'), later: build('later') });

export const isTicked = (item: AgendaItem): boolean => (item.kind === 'restock' ? item.ordered : item.done);

export const withTicked = (entry: AgendaEntry, ticked: boolean): AgendaEntry => (entry.kind === 'restock' ? { ...entry, ordered: ticked } : { ...entry, done: ticked });

export function keptRow(rows: AgendaEntry[], key: string): KeptRow | undefined {
    const at = rows.findIndex((row) => itemKey(row) === key);
    const entry = rows[at];
    return entry && { entry, before: rows.slice(0, at).map(itemKey) };
}

export function withKept(listed: AgendaEntry[], kept: KeptRow[]): AgendaEntry[] {
    const rows = [...listed];
    for (const { entry, before } of kept) rows.splice(rows.findLastIndex((row) => before.includes(itemKey(row))) + 1, 0, entry);
    return rows;
}

export function heldAgenda(planning: Planning, held: HeldRow[]): AgendaLists {
    const listed = agendaLists((group) => agendaOf(planning, group));
    const known = new Set(AGENDA_GROUPS.flatMap((group) => listed[group].map(itemKey)));
    const gone = held.filter((row) => !known.has(itemKey(row.entry)));
    return agendaLists((group) => withKept(listed[group], gone.filter((row) => row.group === group)));
}
