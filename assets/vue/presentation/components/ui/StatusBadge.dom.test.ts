import { createApp, h, nextTick } from 'vue';
import { Ban } from '@lucide/vue';
import { afterEach, describe, expect, it } from 'vitest';
import StatusBadge from './StatusBadge.vue';
import { find, found } from '../../domHarness.ts';

let host: HTMLElement;

afterEach(() => host.remove());

type Props = InstanceType<typeof StatusBadge>['$props'];

async function render(props: Props) {
    host = document.createElement('div');
    document.body.append(host);
    createApp({ render: () => h(StatusBadge, props, () => 'Label') }).mount(host);
    await nextTick();
    return find('.status-badge', host);
}

describe('StatusBadge', () => {
    it.each(['neutral', 'warning', 'danger', 'success'] satisfies NonNullable<Props['tone']>[])('draws an aria-hidden icon for the %s tone', async (tone) => {
        const badge = await render({ tone });

        expect(badge.classList.contains(`status-badge--${tone}`)).toBe(true);
        expect(badge.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
    });

    it('draws no icon when told not to', async () => {
        const badge = await render({ tone: 'warning', icon: false });

        expect(badge.querySelector('svg')).toBeNull();
    });

    it('draws the icon it is given in place of the default', async () => {
        const defaultBadge = await render({ tone: 'danger' });
        const defaultMarkup = found(defaultBadge.querySelector('svg'), Element).innerHTML;
        host.remove();

        const badge = await render({ tone: 'danger', icon: Ban });

        expect(found(badge.querySelector('svg[aria-hidden="true"]'), Element).innerHTML).not.toBe(defaultMarkup);
    });
});
