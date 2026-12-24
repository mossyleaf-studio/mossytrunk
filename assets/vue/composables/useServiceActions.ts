import { useI18n } from 'vue-i18n';
import type { Service } from '../domain/service.ts';
import type { ConnectedServices } from './useConnectedServices.ts';
import { useToast } from './useToast.ts';

export function useServiceActions({ services, loadServices }: ConnectedServices) {
    const { t } = useI18n();
    const toast = useToast();

    async function run(action: () => Promise<unknown>, message: string) {
        await toast.attempt(action, message);
        await loadServices();
    }

    async function onSaved(service: Pick<Service, 'key' | 'label'>, added: boolean) {
        toast.success(t(added ? 'settings.services.added' : 'settings.services.updated', { label: service.label }));
        await loadServices();
    }

    const onRemove = (service: Pick<Service, 'key' | 'label'>) => run(() => services.remove(service.key), t('settings.services.removed', { label: service.label }));
    const onDisconnect = (service: Pick<Service, 'key' | 'label'>) => run(() => services.disconnect(service.key), t('settings.services.disconnected', { label: service.label }));

    return { onSaved, onRemove, onDisconnect };
}
