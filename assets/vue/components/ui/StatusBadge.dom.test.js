import { createApp, h, nextTick } from 'vue';
import { Ban } from '@lucide/vue';
import { afterEach, describe, expect, it } from 'vitest';
import StatusBadge from './StatusBadge.vue';

let host;

afterEach(() => host.remove());

async function render(props) {
    host = document.createElement('div');
    document.body.append(host);
    createApp({ render: () => h(StatusBadge, props, () => 'Label') }).mount(host);
    await nextTick();
    return host.querySelector('.status-badge');
}

describe('StatusBadge', () => {
    it.each(['neutral', 'warning', 'danger', 'success'])('draws an aria-hidden icon for the %s tone', async (tone) => {
        const badge = await render({ tone });

        expect(badge.classList.contains(`status-badge--${tone}`)).toBe(true);
        expect(badge.querySelector('svg[aria-hidden="true"]')).not.toBeNull();
    });

    it('draws the icon it is given in place of the default', async () => {
        const defaultBadge = await render({ tone: 'danger' });
        const defaultMarkup = defaultBadge.querySelector('svg').innerHTML;
        host.remove();

        const badge = await render({ tone: 'danger', icon: Ban });

        expect(badge.querySelector('svg[aria-hidden="true"]').innerHTML).not.toBe(defaultMarkup);
    });
});
