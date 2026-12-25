import { computed, ref } from 'vue';
import type { Service } from '../domain/service.ts';
import { addService, disconnectService, importCatalogue, loadServices, readCatalogue, removeService, updateService } from '../infrastructure/api/services.ts';

export function useServices() {
    const services = ref<Service[]>([]);
    const added = computed(() => services.value.filter((service) => service.connection));

    async function load() {
        await loadServices(services);
    }

    return { services, added, load, add: addService, update: updateService, remove: removeService, disconnect: disconnectService, importCatalogue, readCatalogue };
}
