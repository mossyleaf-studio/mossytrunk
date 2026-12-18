import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { readStored, writeStored } from './storage.ts';
import { BY_DISCOUNT } from './useSupplierOrderPricing.ts';

const DRAFT_KEY = 'mossytrunk.supplier-order-draft';
const DRAFT_DELAY = 300;

export function useSupplierOrderDraft({ form, adjustBy, paid, blank, supplierId, enabled }) {
    const restored = ref(false);
    const otherKept = ref(false);
    const keepsDraft = () => enabled && !otherKept.value;
    let timer = null;

    const write = (draft) => writeStored('localStorage', DRAFT_KEY, draft);

    function cancelSave() {
        clearTimeout(timer);
        timer = null;
    }

    function save() {
        cancelSave();
        write({ form, adjustBy: adjustBy.value, paid: paid.value });
    }

    function discard() {
        write(null);
        Object.assign(form, blank());
        adjustBy.value = BY_DISCOUNT;
        paid.value = null;
        restored.value = false;
    }

    function forget() {
        cancelSave();
        if (keepsDraft()) write(null);
    }

    onMounted(() => {
        if (!enabled) return;
        const draft = readStored('localStorage', DRAFT_KEY, null);
        if (!draft?.form?.lines?.length && !draft?.form?.supplierId) return;
        if (supplierId && draft.form.supplierId && draft.form.supplierId !== supplierId) {
            otherKept.value = true;
            return;
        }
        Object.assign(form, { ...blank(), ...draft.form, lines: (draft.form.lines ?? []).map((line) => ({ group: null, ...line })), supplierId: supplierId || draft.form.supplierId });
        adjustBy.value = draft.adjustBy ?? BY_DISCOUNT;
        paid.value = draft.paid ?? null;
        restored.value = true;
    });

    watch([form, adjustBy, paid], () => {
        if (!keepsDraft()) return;
        cancelSave();
        timer = setTimeout(save, DRAFT_DELAY);
    }, { deep: true });

    onBeforeUnmount(() => {
        if (timer !== null && keepsDraft()) save();
    });

    return { restored, otherKept, discard, forget };
}
