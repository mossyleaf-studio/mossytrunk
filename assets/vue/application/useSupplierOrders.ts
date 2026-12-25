import { ref } from 'vue';
import type { SupplierOrder } from '../domain/supplierOrder.ts';
import { createSupplierOrder, deleteSupplierOrder, listSupplierOrders, loadSupplierOrder, loadSupplierOrders, mergeSupplierOrders, receiveSupplierOrder, updateSupplierOrder } from '../infrastructure/api/supplierOrders.ts';

export function useSupplierOrders() {
    const orders = ref<SupplierOrder[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadSupplierOrders(orders, loadError);
    };

    return { orders, loadError, load, loadOne: loadSupplierOrder, create: createSupplierOrder, update: updateSupplierOrder, remove: deleteSupplierOrder, receive: receiveSupplierOrder, merge: mergeSupplierOrders, list: listSupplierOrders };
}
