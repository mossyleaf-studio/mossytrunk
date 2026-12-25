import { ref } from 'vue';
import type { Customer, CustomerPayload } from '../domain/customer.ts';
import { createCustomer, deleteCustomer, loadCustomers, updateCustomer } from '../infrastructure/api/customers.ts';

export function useCustomers() {
    const customers = ref<Customer[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadCustomers(customers, loadError);
    };
    const save = (id: string | undefined, payload: CustomerPayload) => (id ? updateCustomer(id, payload) : createCustomer(payload));

    async function createAndReload(payload: CustomerPayload) {
        const customer = await createCustomer(payload);
        await load();
        return customer;
    }

    return { customers, loadError, load, save, createAndReload, remove: deleteCustomer };
}
