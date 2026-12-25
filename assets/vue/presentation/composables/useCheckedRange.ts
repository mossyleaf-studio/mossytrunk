export function toggleIds(checked: readonly string[], ids: readonly string[], on: boolean) {
    const target = new Set(ids);
    return on ? [...new Set([...checked, ...target])] : checked.filter((id) => !target.has(id));
}

export function useCheckedRange(checkedIds: { value: string[] }, orderedIds: () => string[]) {
    let anchor: string | null = null;
    let extending = false;

    const noteShift = (event: { shiftKey: boolean }) => {
        extending = event.shiftKey;
    };

    function rangeTo(id: string) {
        const ids = orderedIds();
        const from = extending && anchor !== null ? ids.indexOf(anchor) : -1;
        const to = ids.indexOf(id);
        return from >= 0 && to >= 0 ? ids.slice(Math.min(from, to), Math.max(from, to) + 1) : [id];
    }

    function setChecked(id: string, checked: boolean) {
        const checkedSet = new Set(checkedIds.value);
        for (const rangeId of rangeTo(id)) {
            if (checked) {
                checkedSet.add(rangeId);
            } else {
                checkedSet.delete(rangeId);
            }
        }
        checkedIds.value = [...checkedSet];
        anchor = id;
        extending = false;
    }

    return { noteShift, setChecked };
}
