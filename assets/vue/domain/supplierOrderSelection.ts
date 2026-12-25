import { lineKey, membersOf, type GroupedLine, type PriceGroup } from './supplierOrderGroups.ts';

type KeyedLine = GroupedLine & { productId: string; variant: string | null };

export const pickedIndices = (lines: KeyedLine[], keys: string[]): number[] => lines.flatMap((line, index) => (keys.includes(lineKey(line)) ? [index] : []));

export const looseIndices = (lines: GroupedLine[]): number[] => lines.flatMap((line, index) => (line.group ? [] : [index]));

export const itemsOf = (lines: GroupedLine[], id: string): number => membersOf(lines, id).reduce((sum, index) => sum + (lines[index].quantity ?? 0), 0);

export const joinableGroups = (lines: GroupedLine[], groups: PriceGroup[], picked: number[]): PriceGroup[] => groups.filter((group) => picked.some((index) => lines[index].group !== group.id));

export const canRelease = (lines: GroupedLine[], picked: number[]): boolean => picked.some((index) => lines[index].group !== null);
