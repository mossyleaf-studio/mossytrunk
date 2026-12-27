import { onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';
import type { Cents } from '../domain/cents.ts';
import { isFields } from '../infrastructure/payloadGuards.ts';
import { readStored, writeStored } from '../infrastructure/storage.ts';
import type { SupplierOrderForm } from '../domain/supplierOrderPayload.ts';
import type { SupplierOrderFormLine } from '../domain/supplierOrder.ts';
import { BY_DISCOUNT } from './useSupplierOrderPricing.ts';

const DRAFT_KEY = 'mossytrunk.supplier-order-draft';
const DRAFT_DELAY = 300;

interface DraftState {
    form: SupplierOrderForm;
    adjustBy: Ref<string>;
    paid: Ref<Cents | null>;
    blank: () => SupplierOrderForm;
    supplierId: string;
    enabled: boolean;
}

type StoredLine = Omit<SupplierOrderFormLine, 'group'> & { group?: string | null };

interface StoredDraft {
    form?: Partial<Omit<SupplierOrderForm, 'lines'>> & { lines?: StoredLine[] };
    adjustBy?: string;
    paid?: Cents | null;
}

export function useSupplierOrderDraft({ form, adjustBy, paid, blank, supplierId, enabled }: DraftState) {
    const restored = ref(false);
    const otherKept = ref(false);
    const keepsDraft = () => enabled && !otherKept.value;
    let timer: ReturnType<typeof setTimeout> | null = null;

    const write = (draft: unknown) => writeStored('localStorage', DRAFT_KEY, draft);

    function cancelSave() {
        if (timer !== null) clearTimeout(timer);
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
        const draft = readStored<StoredDraft | null>('localStorage', DRAFT_KEY, null, (value): value is StoredDraft => isFields(value));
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
