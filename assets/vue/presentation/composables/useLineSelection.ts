import { computed, ref, type Ref } from 'vue';
import type { SupplierOrderFormLine } from '../../domain/supplierOrder.ts';
import { lineKey, membersOf, moveLines, moveToNewGroup, removeLine, ungroup, type PriceGroup } from '../../domain/supplierOrderGroups.ts';
import { canRelease, joinableGroups, pickedIndices } from '../../domain/supplierOrderSelection.ts';

export function useLineSelection(lines: Ref<SupplierOrderFormLine[]>, groups: Ref<PriceGroup[]>) {
    const selected = ref<string[]>([]);
    const picked = computed(() => pickedIndices(lines.value, selected.value));
    const joinable = computed(() => joinableGroups(lines.value, groups.value, picked.value));
    const releasable = computed(() => canRelease(lines.value, picked.value));
    const grouped = () => ({ lines: lines.value, groups: groups.value });
    const indexOfKey = (key: string) => lines.value.findIndex((line) => lineKey(line) === key);

    const toggle = (key: string) => { selected.value = selected.value.includes(key) ? selected.value.filter((other) => other !== key) : [...selected.value, key]; };

    function remove(index: number) {
        selected.value = selected.value.filter((key) => key !== lineKey(lines.value[index]));
        removeLine(grouped(), index);
    }

    function newGroup(): string {
        const { id } = moveToNewGroup(grouped(), picked.value);
        selected.value = [];
        return id;
    }

    function addTo(id: string): string {
        moveLines(grouped(), picked.value, id);
        selected.value = [];
        return id;
    }

    function release(): number {
        const first = lineKey(lines.value[picked.value.filter((index) => lines.value[index].group)[0]]);
        moveLines(grouped(), picked.value, null);
        selected.value = [];
        return indexOfKey(first);
    }

    function dissolve(id: string): number {
        const first = lineKey(lines.value[membersOf(lines.value, id)[0]]);
        ungroup(grouped(), id);
        selected.value = [];
        return indexOfKey(first);
    }

    return { selected, picked, joinable, releasable, toggle, remove, newGroup, addTo, release, dissolve };
}
