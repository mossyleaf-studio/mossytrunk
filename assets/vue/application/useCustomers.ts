import { ref } from 'vue';
import type { Customer, CustomerPayload } from '../domain/customer.ts';
import { deleteCustomer, loadCustomers, saveCustomer } from '../infrastructure/api/customers.ts';

export function useCustomers() {
    const customers = ref<Customer[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadCustomers(customers, loadError);
    };

    async function createAndReload(payload: CustomerPayload) {
        const customer = await saveCustomer(undefined, payload);
        await load();
        return customer;
    }

    return { customers, loadError, load, save: saveCustomer, createAndReload, remove: deleteCustomer };
}
