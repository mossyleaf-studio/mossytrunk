import { lineKey, type GroupedLine, type PriceGroup } from './supplierOrderGroups.ts';

type KeyedLine = GroupedLine & { productId: string; variant: string | null };

export const pickedIndices = (lines: KeyedLine[], keys: string[]): number[] => lines.flatMap((line, index) => (keys.includes(lineKey(line)) ? [index] : []));

export const looseIndices = (lines: GroupedLine[]): number[] => lines.flatMap((line, index) => (line.group ? [] : [index]));

export const itemsOf = (lines: GroupedLine[], id: string): number => lines.filter((line) => line.group === id).reduce((sum, line) => sum + (line.quantity ?? 0), 0);

export const joinableGroups = (lines: GroupedLine[], groups: PriceGroup[], picked: number[]): PriceGroup[] => groups.filter((group) => lines.some((line, index) => picked.includes(index) && line.group !== group.id));

export const canRelease = (lines: GroupedLine[], picked: number[]): boolean => lines.some((line, index) => picked.includes(index) && line.group !== null);
