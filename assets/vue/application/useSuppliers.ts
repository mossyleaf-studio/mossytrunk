import { ref } from 'vue';
import type { Supplier, SupplierPayload } from '../domain/supplier.ts';
import { loadSuppliers, saveSupplier } from '../infrastructure/api/suppliers.ts';

export function useSuppliers() {
    const suppliers = ref<Supplier[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadSuppliers(suppliers, loadError);
    };
    const saveAndReload = async (id: string | null | undefined, payload: SupplierPayload) => {
        const supplier = await saveSupplier(id, payload);
        await load();
        return supplier;
    };

    return { suppliers, loadError, load, save: saveSupplier, saveAndReload };
}
