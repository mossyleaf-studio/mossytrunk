import { nextTick } from 'vue';

const MOVERS = '.agenda-block__heading, .agenda-row, .agenda-block .empty-state, .planning-page__overview';

export async function slideThrough(scope: HTMLElement | null, change: () => void) {
    const movers = () => [...(scope?.querySelectorAll<HTMLElement>(MOVERS) ?? [])];
    const tops = new Map(movers().map((element) => [element, element.getBoundingClientRect().top]));
    change();
    await nextTick();
    for (const element of movers()) {
        const was = tops.get(element);
        delete element.dataset['sliding'];
        element.style.transition = 'none';
        element.style.translate = '';
        const shift = was === undefined ? 0 : was - element.getBoundingClientRect().top;
        element.style.translate = shift ? `0 ${shift}px` : '';
        element.getBoundingClientRect();
        element.style.transition = '';
        if (!shift) continue;
        element.dataset['sliding'] = '';
        element.style.translate = '';
    }
}
