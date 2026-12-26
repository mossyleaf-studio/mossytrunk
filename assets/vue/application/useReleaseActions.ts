import type { Ref } from 'vue';
import type { AgendaItem, Release } from '../domain/planning.ts';
import { cancelRelease, tickCommissionWork, tickReleaseStep, tickRestock } from '../infrastructure/api/planning.ts';
import { t } from '../i18n/index.ts';
import { useMutation } from './useMutation.ts';
import { useSaved } from './useSaved.ts';
import { useToast } from './useToast.ts';

type Reload = () => Promise<unknown> | unknown;

function tickItem(item: AgendaItem, done: boolean) {
    if (item.kind === 'commission') return tickCommissionWork(item.id, done);
    return item.kind === 'restock' ? tickRestock(item.id, done) : tickReleaseStep(item.release.id, item.label, done);
}

export function useReleaseActions({ reload, busy }: { reload: Reload; busy?: Ref<boolean> | undefined }) {
    const toast = useToast();
    const saved = useSaved({ reload });
    const { run, busy: saving } = useMutation({ reload, busy });
    const { run: hold } = useMutation({ busy: saving });
    const tickThenReload = (write: () => Promise<unknown>) => hold(async () => {
        await toast.attempt(write);
        await reload();
    });

    return {
        saved: (name: string, planned: boolean) => saved(t(planned ? 'planning.toast.planned' : 'planning.toast.replanned', { name })),
        cancelled: (name: string, release: Pick<Release, 'id'>) => run(() => cancelRelease(release.id), t('planning.toast.cancelled', { name })),
        ticked: (release: Pick<Release, 'id'>, step: string, done: boolean) => tickThenReload(() => tickReleaseStep(release.id, step, done)),
        tickedItem: (item: AgendaItem, done: boolean) => tickThenReload(() => tickItem(item, done)),
    };
}
